<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\DTO;

use Johncms\Modules\Library\Domain\Enums\ArticleListStatus;

/** What the list of the articles in the panel is narrowed by, as its query string carries it. */
final readonly class ArticleListFilter
{
    public function __construct(
        public string $search = '',
        public int $sectionId = 0,
        public ArticleListStatus $status = ArticleListStatus::ANY,
    ) {
    }

    public function withSearch(string $search): self
    {
        return new self($search, $this->sectionId, $this->status);
    }

    public function withSection(int $sectionId): self
    {
        return new self($this->search, $sectionId, $this->status);
    }

    public function withStatus(ArticleListStatus $status): self
    {
        return new self($this->search, $this->sectionId, $status);
    }
}
