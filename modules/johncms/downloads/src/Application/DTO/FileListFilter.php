<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListSort;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;

/** What the list of the files in the panel is narrowed by and how it is ordered, as its query string carries it. */
final readonly class FileListFilter
{
    public function __construct(
        public string $search = '',
        public int $sectionId = 0,
        public DownloadFileListStatus $status = DownloadFileListStatus::ANY,
        public int $authorId = 0,
        public DownloadFileListSort $sort = DownloadFileListSort::DATE,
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

    public function withStatus(DownloadFileListStatus $status): self
    {
        return $this->with(status: $status);
    }

    public function withAuthor(int $authorId): self
    {
        return $this->with(authorId: $authorId);
    }

    public function withSort(DownloadFileListSort $sort, SortDirection $direction): self
    {
        return $this->with(sort: $sort, direction: $direction);
    }

    /** Whether the list is ordered as it is when nothing is asked: the newest first. */
    public function hasDefaultOrder(): bool
    {
        return $this->sort === DownloadFileListSort::DATE && $this->direction === SortDirection::DESC;
    }

    private function with(
        ?string $search = null,
        ?int $sectionId = null,
        ?DownloadFileListStatus $status = null,
        ?int $authorId = null,
        ?DownloadFileListSort $sort = null,
        ?SortDirection $direction = null,
    ): self {
        return new self(
            search: $search ?? $this->search,
            sectionId: $sectionId ?? $this->sectionId,
            status: $status ?? $this->status,
            authorId: $authorId ?? $this->authorId,
            sort: $sort ?? $this->sort,
            direction: $direction ?? $this->direction,
        );
    }
}
