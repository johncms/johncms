<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\UseCases\DeleteArticlesUseCase;
use Johncms\Modules\Library\Application\View\LibraryDialogResponder;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;

/**
 * What a moderator does to an article from the list of the panel: publishing it, taking it back
 * from the readers, deleting it or its cover. Each action leads back to the list as it was; what
 * cannot be undone asks first in a dialog.
 */
final readonly class ArticleActionsController
{
    public const string PUBLISH_ALL_URL = ArticleListControls::ARTICLES_PATH . '/publish-all';

    public function __construct(
        private LibraryTextRepositoryInterface $articles,
        private DeleteArticlesUseCase $deleteArticles,
        private ArticleCoversInterface $covers,
        private ArticleListControls $listControls,
        private LibraryDialogResponder $dialogs,
        private Session $session,
    ) {
    }

    public function publish(Request $request, int $id): ViewResponse
    {
        $article = $this->article($id);
        $this->articles->setPublished($id, true);

        $this->report(__('The article "%s" is published.', $this->name($article)));
        redirect($this->listControls->returnUrl($request->body('back'), ArticleListControls::AWAITING_URL));
    }

    public function unpublish(Request $request, int $id): ViewResponse
    {
        $article = $this->article($id);
        $this->articles->setPublished($id, false);

        $this->report(__('The article "%s" is hidden from the readers and waits for moderation again.', $this->name($article)));
        redirect($this->listControls->returnUrl($request->body('back')));
    }

    public function publishAllDialog(Request $request): ViewResponse
    {
        return $this->dialogs->respond($request->isXmlHttpRequest(), '@library/admin/publish-all-dialog.twig', [
            'title'     => __('Publish all'),
            'total'     => $this->articles->countAwaitingModeration(),
            'action'    => self::PUBLISH_ALL_URL,
            'close_url' => ArticleListControls::AWAITING_URL,
        ]);
    }

    public function publishAll(): ViewResponse
    {
        $this->articles->publishAllAwaiting();

        $this->report(__('All the articles waiting for moderation are published.'));
        redirect(ArticleListControls::PATH);
    }

    public function deleteDialog(Request $request, int $id): ViewResponse
    {
        return $this->deletionDialog(
            $request,
            $this->article($id),
            __('Delete the article?'),
            __('Its comments, tags and rating are deleted with it. This cannot be undone.'),
            '/delete',
            $this->listControls->returnUrl($request->queryParam('back')),
        );
    }

    public function delete(Request $request, int $id): ViewResponse
    {
        $article = $this->article($id);
        $this->deleteArticles->execute([$id]);

        $this->report(__('Article "%s" has been deleted.', $this->name($article)));
        redirect($this->listControls->returnUrl($request->body('back')));
    }

    public function deleteCoverDialog(Request $request, int $id): ViewResponse
    {
        return $this->deletionDialog(
            $request,
            $this->article($id),
            __('Delete the cover image?'),
            __('The article stays without a cover. This cannot be undone.'),
            '/cover/delete',
            $this->coverReturnUrl($request->queryParam('back'), $id),
        );
    }

    public function deleteCover(Request $request, int $id): ViewResponse
    {
        $article = $this->article($id);
        $this->covers->delete($id);

        $this->report(__('Cover image for article "%s" has been deleted.', $this->name($article)));
        redirect($this->coverReturnUrl($request->body('back'), $id));
    }

    /** The cover is deleted from the list or from the form of its article, and leads back there. */
    private function coverReturnUrl(string $back, int $id): string
    {
        $form = ArticleListControls::editUrl($id);

        return $back === $form || str_starts_with($back, $form . '?') ? $back : $this->listControls->returnUrl($back);
    }

    private function article(int $id): LibraryText
    {
        return $this->articles->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function name(LibraryText $article): string
    {
        return (string) $article->getAttribute('name');
    }

    private function report(string $message): void
    {
        $this->session->flash('success_message', $message);
    }

    /** @param string $path What the form is posted to, under the address of the article. */
    private function deletionDialog(Request $request, LibraryText $article, string $title, string $warning, string $path, string $back): ViewResponse
    {
        return $this->dialogs->respond($request->isXmlHttpRequest(), '@library/admin/delete-article-dialog.twig', [
            'title'     => $title,
            'name'      => $this->name($article),
            'warning'   => $warning,
            'action'    => ArticleListControls::ARTICLES_PATH . '/' . $article->getKey() . $path,
            'close_url' => $back,
        ]);
    }
}
