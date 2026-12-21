<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\DTO\ArticleBulkResultDTO;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\UseCases\ApplyArticleBulkActionUseCase;
use Johncms\Modules\Library\Application\View\LibraryDialogResponder;
use Johncms\Modules\Library\Domain\Enums\ArticleBulkAction;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

/**
 * What is done at once to the articles chosen in the list of the panel: publishing, hiding, moving
 * to another section, deleting. The choice is posted twice — first it is shown in a dialog to be
 * confirmed, then, with "confirmed", it is carried out and the list is opened again as it was.
 */
final readonly class ArticleBulkController
{
    public const string URL = ArticleListControls::ARTICLES_PATH . '/bulk';

    /** As many articles as one confirmation lists; the script of the list keeps to it as well. */
    public const int LIMIT = 100;

    public function __construct(
        private LibraryTextRepositoryInterface $articles,
        private LibrarySectionTreeReader $sectionTree,
        private ArticleListControls $listControls,
        private ApplyArticleBulkActionUseCase $applyAction,
        private LibraryDialogResponder $dialogs,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $back = $this->listControls->returnUrl($request->body('back'));
        $action = ArticleBulkAction::tryFrom($request->body('bulk_action'));
        $ids = $this->ids($request->bodyList('ids'));

        if ($action === null || $ids === []) {
            return $this->refusal($request, $back, __('Choose the articles and what to do with them.'));
        }
        if (count($ids) > self::LIMIT) {
            return $this->refusal($request, $back, sprintf(__('Select at most %d articles.'), self::LIMIT));
        }

        $target = null;
        if ($action === ArticleBulkAction::MOVE) {
            $tree = $this->sectionTree->read();
            $targetId = $request->bodyInt('target_section');
            if (! $tree->holdsArticles($targetId)) {
                return $this->refusal($request, $back, __('Choose a section of articles'));
            }
            $target = ['id' => $targetId, 'title' => $tree->pathName($targetId)];
        }

        $articles = $this->articles->findManyForPanel($ids);
        if ($articles->isEmpty()) {
            return $this->refusal($request, $back, __('The chosen articles are gone: somebody has deleted them.'));
        }

        if (! $request->hasBody('confirmed')) {
            return $this->confirmation($request, $back, $action, $articles, $target);
        }

        $result = $this->applyAction->execute($action, $articles, $target['id'] ?? 0);
        $this->session->flash('success_message', $this->report($action, $result));
        redirect($back);
    }

    /**
     * The ids posted, each once; anything that is not one is dropped.
     *
     * @param array<int|string, mixed> $posted
     * @return list<int>
     */
    private function ids(array $posted): array
    {
        $ids = [];
        foreach ($posted as $value) {
            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $ids[(int) $value] = (int) $value;
            }
        }

        return array_values($ids);
    }

    /**
     * @param Collection<int, LibraryText>       $articles
     * @param array{id: int, title: string}|null $target
     */
    private function confirmation(Request $request, string $back, ArticleBulkAction $action, Collection $articles, ?array $target): ViewResponse
    {
        return $this->respond($request, $back, [
            'title'       => match ($action) {
                ArticleBulkAction::PUBLISH   => __('Publish the articles'),
                ArticleBulkAction::UNPUBLISH => __('Unpublish the articles'),
                ArticleBulkAction::MOVE      => __('Move the articles'),
                ArticleBulkAction::DELETE    => __('Delete the articles'),
            },
            'action'      => self::URL,
            'bulk_action' => $action->value,
            'target'      => $target,
            'articles'    => $articles->map(static fn (LibraryText $article): array => [
                'id'       => (int) $article->getKey(),
                'title'    => (string) $article->getAttribute('name'),
                'awaiting' => $article->isAwaiting(),
                'hidden'   => $article->isHidden(),
            ])->values()->all(),
            'error'       => '',
        ]);
    }

    private function refusal(Request $request, string $back, string $error): ViewResponse
    {
        return $this->respond($request, $back, [
            'title'       => __('Bulk actions'),
            'action'      => '',
            'bulk_action' => '',
            'target'      => null,
            'articles'    => [],
            'error'       => $error,
        ]);
    }

    /** @param array<string, mixed> $data */
    private function respond(Request $request, string $back, array $data): ViewResponse
    {
        return $this->dialogs->respond(
            $request->isXmlHttpRequest(),
            '@library/admin/bulk-dialog.twig',
            $data + ['close_url' => $back, 'back' => $back],
        );
    }

    private function report(ArticleBulkAction $action, ArticleBulkResultDTO $result): string
    {
        $done = match ($action) {
            ArticleBulkAction::PUBLISH   => n__('%d article is published.', '%d articles are published.', $result->done),
            ArticleBulkAction::UNPUBLISH => n__('%d article is unpublished.', '%d articles are unpublished.', $result->done),
            ArticleBulkAction::MOVE      => n__('%d article is moved.', '%d articles are moved.', $result->done),
            ArticleBulkAction::DELETE    => n__('%d article is deleted.', '%d articles are deleted.', $result->done),
        };
        $report = sprintf($done, $result->done);

        if ($result->skipped > 0) {
            $report .= ' ' . sprintf(n__('%d article is left as it was.', '%d articles are left as they were.', $result->skipped), $result->skipped);
        }

        return $report;
    }
}
