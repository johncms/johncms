<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Access\LibraryPanelAccess;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTree;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Application\Services\Utils;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverSize;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverStorage;
use Johncms\NavChain;
use Johncms\Validator\Rules\NotEmpty;
use Johncms\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class EditArticleController
{
    /** Longer texts are not offered to the editor: the browser does not cope with them. */
    private const int EDITABLE_TEXT_LENGTH = 500000;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private LibrarySlugService $slugService,
        private LibraryArticlePathService $articlePathService,
        private LibraryCoverStorage $covers,
        private LibraryAccess $libraryAccess,
        private LibraryMessages $messages,
        private LibrarySectionTreeReader $sectionTree,
        private ValidatorInterface $validator,
        private LibraryPanelAccess $panelAccess,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse|ViewResponse
    {
        $article = LibraryText::query()->find($id) ?? throw new PageNotFoundException();

        $isModerator = $this->accessChecker->allows(LibraryPermissions::MODERATE);
        $isOwner = $this->libraryAccess->mayWrite() && (int) $article->uploader_id === $this->currentUser->id();
        if (! $isModerator && ! $isOwner) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Edit Article'),
                    'type'    => 'alert-danger',
                    'message' => __('Access forbidden'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $articleUrl = $this->articlePathService->getArticleUrl($article);
        $this->navChain->add(__('Library'), '/library/');
        $tree = new Tree((int) $article->cat_id);
        $tree->processNavPanel();
        $tree->printNavPanel();
        $this->navChain->add((string) $article->name, $articleUrl);
        $this->navChain->add(__('Edit Article'));

        $sections = $this->sectionTree->read();
        $textEditable = mb_strlen((string) $article->text) < self::EDITABLE_TEXT_LENGTH;
        $values = $request->isPost() ? $this->submitted($request, $article, $isModerator) : [
            'name'       => (string) $article->name,
            'announce'   => (string) $article->announce,
            'text'       => $textEditable ? (string) $article->text : '',
            'tags'       => implode(', ', new Hashtags($id)->getTagNames()),
            'comments'   => (bool) $article->comments,
            'section_id' => (int) $article->cat_id,
            'published'  => (bool) $article->premod,
            'views'      => (int) $article->count_views,
        ];
        $errors = [];

        if ($request->isPost()) {
            $rules = ['name' => [new NotEmpty(__('You have not entered the name'))]];
            if ($textEditable) {
                $rules['text'] = [new NotEmpty(__('You have not entered text'))];
            }
            if ($isModerator) {
                $rules['section_id'] = [new NotEmpty(__('Choose a section of articles'))];
            }
            $result = $this->validator->validate([
                'name'       => $values['name'],
                'text'       => $values['text'],
                'section_id' => $this->isSectionOfArticles($sections, $values['section_id']) ? (string) $values['section_id'] : '',
            ], $rules);

            if ($result->isValid()) {
                $coverSaved = $this->save($request, $article, $values, $textEditable, $isModerator);
                $article->refresh();
                $visible = $isModerator || (bool) $article->premod;

                if (! $coverSaved) {
                    $this->messages->add(__('The changes are saved, but the cover could not be uploaded.'), 'warning');
                } else {
                    $this->messages->add($visible ? __('Changes saved successfully.') : __('Changes saved. The article is shown once a moderator publishes it.'));
                }

                // An article waiting for moderation is seen by the moderators only: its author goes
                // back to its section.
                return new RedirectResponse($visible
                    ? $this->articlePathService->getArticleUrl($article)
                    : ($sections->has((int) $article->cat_id) ? $sections->url((int) $article->cat_id) : '/library/'));
            }
            $errors = $result->getErrors();
        }

        return new ViewResponse('@library/public/article-form.twig', [
            'title'         => __('Edit Article'),
            'page_title'    => __('Edit Article'),
            'creating'      => false,
            'action_url'    => '/library/article/' . $id . '/edit',
            'cancel_url'    => $articleUrl,
            'section'       => null,
            'values'        => $values,
            'errors'        => $errors,
            'text_editable' => $textEditable,
            'cover'         => $this->covers->exists($id, LibraryCoverSize::Big) ? ['id' => $id, 'delete_url' => $this->coverDeletionUrl($id)] : null,
            'moderator'     => $isModerator,
            'sections'      => $isModerator ? $this->sectionsOfArticles($sections) : [],
            'message'       => $this->messages->pull(),
        ]);
    }

    /** The dialog of the panel that deletes the cover and leads back to this form. */
    private function coverDeletionUrl(int $id): string
    {
        return $this->panelAccess->allows()
            ? ArticleListControls::PATH . '/' . $id . '/cover/delete?' . http_build_query(['back' => '/library/article/' . $id . '/edit'])
            : '';
    }

    /** @return array{name: string, announce: string, text: string, tags: string, comments: bool, section_id: int, published: bool, views: int} */
    private function submitted(Request $request, LibraryText $article, bool $isModerator): array
    {
        return [
            'name'       => trim($request->body('name')),
            'announce'   => trim($request->body('announce')),
            'text'       => trim($request->body('text')),
            'tags'       => trim($request->body('tags')),
            'comments'   => $isModerator ? $request->hasBody('comments') : (bool) $article->comments,
            'section_id' => $isModerator ? $request->bodyInt('section_id') : (int) $article->cat_id,
            'published'  => $isModerator ? $request->hasBody('published') : (bool) $article->premod,
            'views'      => $isModerator ? max(0, $request->bodyInt('views')) : (int) $article->count_views,
        ];
    }

    /**
     * @param array{name: string, announce: string, text: string, tags: string, comments: bool, section_id: int, published: bool, views: int} $values
     * @return bool Whether the cover sent with the form, if any, was stored.
     */
    private function save(Request $request, LibraryText $article, array $values, bool $textEditable, bool $isModerator): bool
    {
        $id = (int) $article->getKey();
        $name = mb_substr($values['name'], 0, 100);
        $fields = [
            'name'     => $name,
            'announce' => mb_substr($values['announce'], 0, 500),
        ];
        if ($textEditable) {
            $fields['text'] = $values['text'];
        }
        if ($name !== $article->name || $values['section_id'] !== (int) $article->cat_id) {
            $fields['slug'] = $this->slugService->generateArticleSlug($name, $values['section_id'], $id);
        }
        if ($isModerator) {
            $fields += [
                'cat_id'      => $values['section_id'],
                'premod'      => $values['published'] ? 1 : 0,
                'comments'    => $values['comments'] ? 1 : 0,
                'count_views' => $values['views'],
            ];
        }
        $article->update($fields);

        $hashtags = new Hashtags($id);
        $hashtags->delTags();
        $tags = array_filter(array_map('trim', explode(',', $values['tags'])));
        if ($tags !== []) {
            $hashtags->addTags($tags);
        }

        $image = $request->files->get('image');
        if ($image instanceof UploadedFile) {
            try {
                Utils::imageUpload($id, $image);
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    private function isSectionOfArticles(LibrarySectionTree $sections, int $id): bool
    {
        return ($sections->get($id)['dir'] ?? true) === false;
    }

    /** @return list<array{id: int, name: string}> */
    private function sectionsOfArticles(LibrarySectionTree $sections): array
    {
        $choices = [];
        foreach ($sections->all() as $section) {
            if (! $section['dir']) {
                $choices[] = ['id' => $section['id'], 'name' => $sections->pathName($section['id'])];
            }
        }
        usort($choices, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return $choices;
    }
}
