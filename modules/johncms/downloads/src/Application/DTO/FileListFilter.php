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
        public DownloadFileListSort $sort = DownloadFileListSort::DATE,
        public SortDirection $direction = SortDirection::DESC,
    ) {
    }

    public function withSearch(string $search): self
    {
        return new self(search: $search, sectionId: $this->sectionId, status: $this->status, sort: $this->sort, direction: $this->direction);
    }

    public function withSection(int $sectionId): self
    {
        return new self(search: $this->search, sectionId: $sectionId, status: $this->status, sort: $this->sort, direction: $this->direction);
    }

    public function withStatus(DownloadFileListStatus $status): self
    {
        return new self(search: $this->search, sectionId: $this->sectionId, status: $status, sort: $this->sort, direction: $this->direction);
    }

    public function withSort(DownloadFileListSort $sort, SortDirection $direction): self
    {
        return new self(search: $this->search, sectionId: $this->sectionId, status: $this->status, sort: $sort, direction: $direction);
    }

    /** Whether the list is ordered as it is when nothing is asked: the newest first. */
    public function hasDefaultOrder(): bool
    {
        return $this->sort === DownloadFileListSort::DATE && $this->direction === SortDirection::DESC;
    }
}
