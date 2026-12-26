<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\DTO\ArticleFormDTO;
use Johncms\Modules\Library\Application\Exceptions\ArticleFormException;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Application\UseCases\SaveArticleUseCase;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;
use Johncms\NavChain;
use Johncms\Seo\MetaTags;
use Johncms\Utils\DateFormatterInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * An article of the library in the panel: a new one or a saved one, on the same form. Saving leads
 * back to the list as it was.
 */
final readonly class ArticleFormController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private LibraryTextRepositoryInterface $articles,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryArticlePathService $articlePaths,
        private SaveArticleUseCase $saveArticle,
        private ArticleListControls $listControls,
        private ArticleCoversInterface $covers,
        private DateFormatterInterface $dateFormatter,
        private Session $session,
    ) {
    }

    public function create(Request $request): ViewResponse
    {
        $form = new ArticleFormDTO(sectionId: $request->queryInt('section'), published: true, views: 0, meta: new MetaTags());

        return $this->renderCreate($form, [], $request->queryParam('back'));
    }

    public function store(Request $request): ViewResponse
    {
        $form = $this->fromRequest(request: $request, article: null, textEditable: true, linkedByDefault: true);

        try {
            $saved = $this->saveArticle->create($form, (int) $this->currentUser->id(), $this->currentUser->user()->name);
        } catch (ArticleFormException $e) {
            return $this->renderCreate($form, $e->errors, $request->body('back'));
        }

        $this->finish(
            (int) $saved->article->getKey(),
            $saved->coverSaved,
            __('Article added'),
            $this->listControls->returnUrl($request->body('back'), ArticleListControls::PATH . '?section=' . $form->sectionId),
        );
    }

    public function edit(Request $request, int $id): ViewResponse
    {
        $article = $this->article($id);

        return $this->renderEdit($article, new ArticleFormDTO(
            sectionId: (int) $article->getAttribute('cat_id'),
            name: (string) $article->getAttribute('name'),
            announce: (string) $article->getAttribute('announce'),
            text: $this->saveArticle->mayEditText($article) ? (string) $article->getAttribute('text') : null,
            tags: implode(', ', new Hashtags($id)->getTagNames()),
            comments: (bool) $article->getAttribute('comments'),
            published: $article->isPublished(),
            views: (int) $article->getAttribute('count_views'),
            slug: $this->articlePaths->getArticleSlug($article),
            // A saved article keeps its address when it is renamed.
            slugLinked: false,
            meta: $article->metaTags(),
        ), [], $request->queryParam('back'));
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $article = $this->article($id);
        $form = $this->fromRequest(
            request: $request,
            article: $article,
            textEditable: $this->saveArticle->mayEditText($article),
            linkedByDefault: false,
        );

        try {
            $saved = $this->saveArticle->update($article, $form);
        } catch (ArticleFormException $e) {
            return $this->renderEdit($article, $form, $e->errors, $request->body('back'));
        }

        $this->finish($id, $saved->coverSaved, __('Changes saved successfully.'), $this->listControls->returnUrl($request->body('back')));
    }

    /** Back to the list, or to the form when the cover is still to be dealt with. */
    private function finish(int $id, bool $coverSaved, string $message, string $listUrl): never
    {
        if (! $coverSaved) {
            $this->session->flash('error_message', __('The article is saved, but its cover could not be uploaded.'));
            redirect(ArticleListControls::editUrl($id, $listUrl));
        }

        $this->session->flash('success_message', $message);
        redirect($listUrl);
    }

    private function article(int $id): LibraryText
    {
        return $this->articles->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function fromRequest(Request $request, ?LibraryText $article, bool $textEditable, bool $linkedByDefault): ArticleFormDTO
    {
        $cover = $request->files->get('image');

        return new ArticleFormDTO(
            sectionId: $request->bodyInt('section'),
            name: $request->body('name'),
            announce: $request->body('announce'),
            text: $textEditable ? $request->body('text') : null,
            tags: $request->body('tags'),
            comments: $request->hasBody('comments'),
            // An article of the queue stays in it until it is published here or hidden from the list.
            published: $request->hasBody('published') ? true : ($article?->isAwaiting() ? null : false),
            views: max(0, $request->bodyInt('views')),
            slug: $request->body('slug'),
            slugLinked: $request->hasBody('slug_binding_present') ? $request->hasBody('slug_linked') : $linkedByDefault,
            coverPath: $cover instanceof UploadedFile ? $cover->getPathname() : null,
            meta: new MetaTags($request->body('meta_title'), $request->body('meta_description')),
        );
    }

    /** @param array<string, list<string>> $errors */
    private function renderCreate(ArticleFormDTO $form, array $errors, string $back): ViewResponse
    {
        return $this->render(__('Write Article'), $form, $errors, $back, [
            'form_action'      => ArticleListControls::ARTICLES_PATH . '/new',
            'is_new'           => true,
            'awaiting'         => false,
            'text_editable'    => true,
            'site_url'         => '',
            'delete_url'       => '',
            'cover'            => '',
            'cover_delete_url' => '',
            'facts'            => null,
        ]);
    }

    /** @param array<string, list<string>> $errors */
    private function renderEdit(LibraryText $article, ArticleFormDTO $form, array $errors, string $back): ViewResponse
    {
        $id = (int) $article->getKey();
        $listUrl = $this->listControls->returnUrl($back);
        $baseUrl = ArticleListControls::ARTICLES_PATH . '/' . $id;
        $authorId = (int) $article->getAttribute('uploader_id');

        return $this->render(__('Edit Article'), $form, $errors, $back, [
            'form_action'      => $baseUrl . '/edit',
            'is_new'           => false,
            'awaiting'         => $article->isAwaiting(),
            'text_editable'    => $form->text !== null,
            'site_url'         => $this->articlePaths->getArticleUrl($article),
            'delete_url'       => $baseUrl . '/delete?' . http_build_query(['back' => $listUrl]),
            'cover'            => $this->covers->pageCoverUrl($id),
            // The dialog leads back to this form, which leads back to the list.
            'cover_delete_url' => $baseUrl . '/cover/delete?' . http_build_query(['back' => ArticleListControls::editUrl($id, $listUrl)]),
            'facts'            => [
                'id'        => $id,
                'author'    => (string) $article->getAttribute('uploader'),
                'author_id' => $authorId > 0 ? $authorId : null,
                'date'      => $this->dateFormatter->format((int) $article->getAttribute('time')),
                'comments'  => (int) $article->getAttribute('comm_count'),
            ],
        ]);
    }

    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed>        $data
     */
    private function render(string $title, ArticleFormDTO $form, array $errors, string $back, array $data): ViewResponse
    {
        $listUrl = $this->listControls->returnUrl($back);
        $this->navChain->add(__('Library'), $listUrl);
        $this->navChain->add($title);

        return new ViewResponse('@library/admin/article-form.twig', $data + [
            'title'           => $title,
            'page_title'      => $title,
            'module_menu'     => [ArticleListControls::PATH => true],
            'fields'          => $form,
            'sections'        => $this->sectionTree->read()->articleSections(),
            'limits'          => [
                'name'     => SaveArticleUseCase::MAX_NAME,
                'announce' => SaveArticleUseCase::MAX_ANNOUNCE,
                'slug'     => LibrarySlugService::MAX_LENGTH,
            ],
            'errors'          => $errors,
            // As it came: a form opened from elsewhere leads to the section of the article once it is saved.
            'back'            => $back,
            'list_url'        => $listUrl,
            'slug_url'        => LibrarySlugController::URL,
            'success_message' => (string) $this->session->getFlash('success_message'),
            'error_message'   => (string) $this->session->getFlash('error_message'),
        ]);
    }
}
