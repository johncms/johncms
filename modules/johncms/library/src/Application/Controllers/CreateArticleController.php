<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Application\Services\Utils;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\NavChain;
use Johncms\Validator\Rules\Flood;
use Johncms\Validator\Rules\NotEmpty;
use Johncms\Validator\ValidationResult;
use Johncms\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class CreateArticleController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private LibrarySlugService $slugService,
        private LibraryArticlePathService $articlePathService,
        private LibraryCategoryPathService $categoryPathService,
        private LibraryAccess $libraryAccess,
        private LibraryMessages $messages,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse|ViewResponse
    {
        $isModerator = $this->accessChecker->allows(LibraryPermissions::MODERATE);
        $category = LibraryCategory::query()->find(max(0, $request->queryInt('id')));

        // An article goes into a section of articles: one open to the members, any of them for a
        // moderator.
        if ($category === null || $category->dir) {
            throw new PageNotFoundException();
        }
        if (! $isModerator && (! $this->libraryAccess->mayWrite() || (int) $category->user_add === 0)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Write Article'),
                    'type'          => 'alert-danger',
                    'message'       => __('Access denied'),
                    'back_url'      => '/library/',
                    'back_url_name' => __('Library'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $sectionUrl = $this->categoryPathService->getCategoryUrl($category);
        $this->navChain->add(__('Library'), '/library/');
        $tree = new Tree((int) $category->id);
        $tree->processNavPanel();
        $tree->printNavPanel();
        $this->navChain->add(__('Write Article'));

        $values = [
            'name'     => trim($request->body('name')),
            'announce' => trim($request->body('announce')),
            'text'     => trim($request->body('text')),
            'tags'     => trim($request->body('tags')),
            'comments' => ! $request->isPost() || $request->hasBody('comments'),
        ];
        $errors = [];

        if ($request->isPost()) {
            $textFile = $request->files->get('textfile');
            $textFile = $textFile instanceof UploadedFile ? $textFile : null;
            $result = $this->validate($values, $textFile);
            [$text, $result] = $textFile !== null ? $this->readTextFile($textFile, $result) : [$values['text'], $result];

            if ($result->isValid()) {
                return $this->create($request, $category, $values, $text, $isModerator, $sectionUrl);
            }
            $errors = $result->getErrors();
        }

        return new ViewResponse('@library/public/article-form.twig', [
            'title'          => __('Write Article'),
            'page_title'     => __('Write Article'),
            'creating'       => true,
            'action_url'     => '/library/article/create?id=' . $category->id,
            'cancel_url'     => $sectionUrl,
            'section'        => ['name' => (string) $category->name, 'url' => $sectionUrl],
            'values'         => $values + ['section_id' => (int) $category->id, 'published' => $isModerator, 'views' => 0],
            'errors'         => $errors,
            'text_editable'  => true,
            'cover'          => null,
            'moderator'      => false,
            'sections'       => [],
            'message'        => null,
        ]);
    }

    /** @param array{name: string, announce: string, text: string, tags: string, comments: bool} $values */
    private function validate(array $values, ?UploadedFile $textFile): ValidationResult
    {
        $data = ['name' => $values['name'], ValidationResult::FORM_KEY => ''];
        $rules = [
            'name'                     => [new NotEmpty(__('You have not entered the name'))],
            ValidationResult::FORM_KEY => [new Flood(__('You cannot add the Article so often. Please, wait %value% seconds.'))],
        ];
        if ($textFile === null) {
            $data['text'] = $values['text'];
            $rules['text'] = [new NotEmpty(__('You have not entered text'))];
        }

        return $this->validator->validate($data, $rules);
    }

    /**
     * The text of an uploaded .txt file as paragraphs, read as UTF-8, Windows-1251 or KOI8-R.
     *
     * @return array{0: string, 1: ValidationResult}
     */
    private function readTextFile(UploadedFile $file, ValidationResult $result): array
    {
        if (mb_strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION)) !== 'txt') {
            return ['', $result->withError('textfile', __('Invalid file format allowed * .txt'))];
        }

        $content = (string) file_get_contents($file->getPathname());
        if (! mb_check_encoding($content, 'UTF-8')) {
            $converted = mb_check_encoding($content, 'windows-1251') ? @iconv('windows-1251', 'UTF-8', $content) : false;
            if ($converted === false) {
                return ['', $result->withError('textfile', __('The file is invalid encoding, preferably UTF-8'))];
            }
            $content = $converted;
        }

        $paragraphs = [];
        foreach (preg_split('/\R/u', trim($content)) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $paragraphs[] = '<p>' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</p>';
            }
        }

        return $paragraphs !== []
            ? [implode('', $paragraphs), $result]
            : ['', $result->withError('textfile', __('You have not entered text'))];
    }

    /** @param array{name: string, announce: string, text: string, tags: string, comments: bool} $values */
    private function create(Request $request, LibraryCategory $category, array $values, string $text, bool $published, string $sectionUrl): RedirectResponse
    {
        $name = mb_substr($values['name'], 0, 100);
        $article = LibraryText::query()->create([
            'cat_id'      => $category->id,
            'name'        => $name,
            'slug'        => $this->slugService->generateArticleSlug($name, (int) $category->id),
            'announce'    => mb_substr($values['announce'], 0, 500),
            'text'        => $text,
            'uploader'    => $this->currentUser->user()->name,
            'uploader_id' => $this->currentUser->id(),
            'premod'      => $published ? 1 : 0,
            'comments'    => $values['comments'] ? 1 : 0,
            'time'        => time(),
        ]);
        $id = (int) $article->getKey();

        $tags = array_filter(array_map('trim', explode(',', $values['tags'])));
        if ($tags !== []) {
            $hashtags = new Hashtags($id);
            $hashtags->addTags($tags);
            $hashtags->delCache();
        }

        Capsule::table('users')->where('id', $this->currentUser->id())->update(['lastpost' => time()]);

        $image = $request->files->get('image');
        if ($image instanceof UploadedFile) {
            try {
                Utils::imageUpload($id, $image);
            } catch (Throwable) {
                $this->messages->add(__('The article is saved, but its cover could not be uploaded.'), 'warning');

                return new RedirectResponse($published ? $this->articlePathService->getArticleUrl($article) : $sectionUrl);
            }
        }

        if (! $published) {
            $this->messages->add(__('Thank you for what we have written. After checking moderated, your Article will be published in the library.'));

            return new RedirectResponse($sectionUrl);
        }

        $this->messages->add(__('Article added'));

        return new RedirectResponse($this->articlePathService->getArticleUrl($article));
    }
}
