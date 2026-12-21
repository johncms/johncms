<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Library\Application\DTO\ArticleBulkResultDTO;
use Johncms\Modules\Library\Domain\Enums\ArticleBulkAction;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

/**
 * Publishes, hides, moves or deletes the articles chosen in the list of the panel. An article that
 * already is what the action makes of it is skipped and counted apart.
 */
final readonly class ApplyArticleBulkActionUseCase
{
    public function __construct(
        private LibraryTextRepositoryInterface $articles,
        private DeleteArticlesUseCase $deleteArticles,
    ) {
    }

    /**
     * @param Collection<int, LibraryText> $articles
     * @param int                          $target   The section the articles are moved to; only for a move.
     */
    public function execute(ArticleBulkAction $action, Collection $articles, int $target = 0): ArticleBulkResultDTO
    {
        $ids = [];
        foreach ($articles as $article) {
            if ($this->concerns($action, $article, $target)) {
                $ids[] = (int) $article->getKey();
            }
        }

        if ($ids !== []) {
            match ($action) {
                ArticleBulkAction::PUBLISH   => $this->articles->setPublishedMany($ids, true),
                ArticleBulkAction::UNPUBLISH => $this->articles->setPublishedMany($ids, false),
                // The address keeps its last part: the number in it tells the article from its namesakes.
                ArticleBulkAction::MOVE      => $this->articles->moveMany($ids, $target),
                ArticleBulkAction::DELETE    => $this->deleteArticles->execute($ids),
            };
        }

        return new ArticleBulkResultDTO(done: count($ids), skipped: $articles->count() - count($ids));
    }

    private function concerns(ArticleBulkAction $action, LibraryText $article, int $target): bool
    {
        $published = (int) $article->getAttribute('premod') === 1;

        return match ($action) {
            ArticleBulkAction::PUBLISH   => ! $published,
            ArticleBulkAction::UNPUBLISH => $published,
            ArticleBulkAction::MOVE      => (int) $article->getAttribute('cat_id') !== $target,
            ArticleBulkAction::DELETE    => true,
        };
    }
}
