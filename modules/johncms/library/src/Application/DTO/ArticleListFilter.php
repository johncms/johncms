<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\DTO;

use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Johncms\Modules\Library\Domain\Enums\ArticleListSort;
use Johncms\Modules\Library\Domain\Enums\ArticleListStatus;

/** What the list of the articles in the panel is narrowed by and how it is ordered, as its query string carries it. */
final readonly class ArticleListFilter
{
    public function __construct(
        public string $search = '',
        public int $sectionId = 0,
        public ArticleListStatus $status = ArticleListStatus::ANY,
        public ArticleListSort $sort = ArticleListSort::DATE,
        public SortDirection $direction = SortDirection::DESC,
    ) {
    }

    public function withSearch(string $search): self
    {
        return $this->with(search: $search);
    }

    public function withSection(int $sectionId): self
    {
        return $this->with(sectionId: $sectionId);
    }

    public function withStatus(ArticleListStatus $status): self
    {
        return $this->with(status: $status);
    }

    public function withSort(ArticleListSort $sort, SortDirection $direction): self
    {
        return $this->with(sort: $sort, direction: $direction);
    }

    /** Whether the list is ordered as it is when nothing is asked: the newest first. */
    public function hasDefaultOrder(): bool
    {
        return $this->sort === ArticleListSort::DATE && $this->direction === SortDirection::DESC;
    }

    private function with(
        ?string $search = null,
        ?int $sectionId = null,
        ?ArticleListStatus $status = null,
        ?ArticleListSort $sort = null,
        ?SortDirection $direction = null,
    ): self {
        return new self(
            search: $search ?? $this->search,
            sectionId: $sectionId ?? $this->sectionId,
            status: $status ?? $this->status,
            sort: $sort ?? $this->sort,
            direction: $direction ?? $this->direction,
        );
    }
}
