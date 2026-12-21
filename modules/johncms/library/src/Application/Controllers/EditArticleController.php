<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\DTO\ArticleFormDTO;
use Johncms\Modules\Library\Application\Exceptions\ArticleFormException;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Application\UseCases\SaveArticleUseCase;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The author changes what their article says. Its section, address, publication and comments are
 * set by the moderators in the panel, and stay as they are here.
 */
final readonly class EditArticleController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private LibraryArticlePathService $articlePathService,
        private ArticleCoversInterface $covers,
        private LibraryAccess $libraryAccess,
        private LibraryMessages $messages,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryTextRepositoryInterface $articles,
        private SaveArticleUseCase $saveArticle,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse|ViewResponse
    {
        $article = $this->articles->findById($id) ?? throw new PageNotFoundException();

        if (! $this->libraryAccess->mayWrite() || (int) $article->getAttribute('uploader_id') !== $this->currentUser->id()) {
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

        $textEditable = $this->saveArticle->mayEditText($article);
        $form = $this->form($request, $article, $textEditable);
        $errors = [];

        if ($request->isPost()) {
            try {
                return $this->saved($article, $this->saveArticle->update($article, $form)->coverSaved);
            } catch (ArticleFormException $e) {
                $errors = $e->errors;
            }
        }

        $articleUrl = $this->articlePathService->getArticleUrl($article);
        $this->navChain->add(__('Library'), '/library/');
        $tree = new Tree((int) $article->getAttribute('cat_id'));
        $tree->processNavPanel();
        $tree->printNavPanel();
        $this->navChain->add((string) $article->getAttribute('name'), $articleUrl);
        $this->navChain->add(__('Edit Article'));

        return new ViewResponse('@library/public/article-form.twig', [
            'title'         => __('Edit Article'),
            'page_title'    => __('Edit Article'),
            'creating'      => false,
            'action_url'    => '/library/article/' . $id . '/edit',
            // An article waiting for moderation or hidden has no page its author could open.
            'cancel_url'    => $this->returnUrl($article),
            'section'       => null,
            'values'        => $form,
            'errors'        => $errors,
            'text_editable' => $textEditable,
            'cover'         => $this->covers->pageCoverUrl($id),
            'message'       => $this->messages->pull(),
        ]);
    }

    private function form(Request $request, LibraryText $article, bool $textEditable): ArticleFormDTO
    {
        $posted = $request->isPost();
        $cover = $request->files->get('image');

        return new ArticleFormDTO(
            sectionId: (int) $article->getAttribute('cat_id'),
            name: $posted ? $request->body('name') : (string) $article->getAttribute('name'),
            announce: $posted ? $request->body('announce') : (string) $article->getAttribute('announce'),
            text: match (true) {
                ! $textEditable => null,
                $posted         => $request->body('text'),
                default         => (string) $article->getAttribute('text'),
            },
            tags: $posted ? $request->body('tags') : implode(', ', new Hashtags((int) $article->getKey())->getTagNames()),
            comments: (bool) $article->getAttribute('comments'),
            slug: (string) $article->getAttribute('slug'),
            slugLinked: false,
            coverPath: $cover instanceof UploadedFile ? $cover->getPathname() : null,
        );
    }

    private function saved(LibraryText $article, bool $coverSaved): RedirectResponse
    {
        if (! $coverSaved) {
            $this->messages->add(__('The changes are saved, but the cover could not be uploaded.'), 'warning');
        } else {
            $this->messages->add(match (true) {
                $article->isPublished() => __('Changes saved successfully.'),
                $article->isHidden()    => __('Changes saved. The article is hidden by the moderators: the readers do not see it.'),
                default                 => __('Changes saved. The article is shown once a moderator publishes it.'),
            });
        }

        return new RedirectResponse($this->returnUrl($article));
    }

    /** The article, or its section while the article waits for a moderator or is hidden: only they see it then. */
    private function returnUrl(LibraryText $article): string
    {
        if ($article->isPublished()) {
            return $this->articlePathService->getArticleUrl($article);
        }

        $sections = $this->sectionTree->read();
        $sectionId = (int) $article->getAttribute('cat_id');

        return $sections->has($sectionId) ? $sections->url($sectionId) : '/library/';
    }
}
