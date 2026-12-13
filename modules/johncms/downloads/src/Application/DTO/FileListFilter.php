<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;

/** What the list of the files in the panel is narrowed by, as its query string carries it. */
final readonly class FileListFilter
{
    public function __construct(
        public string $search = '',
        public int $sectionId = 0,
        public DownloadFileListStatus $status = DownloadFileListStatus::ANY,
    ) {
    }

    public function withSearch(string $search): self
    {
        return new self(search: $search, sectionId: $this->sectionId, status: $this->status);
    }

    public function withSection(int $sectionId): self
    {
        return new self(search: $this->search, sectionId: $sectionId, status: $this->status);
    }

    public function withStatus(DownloadFileListStatus $status): self
    {
        return new self(search: $this->search, sectionId: $this->sectionId, status: $status);
    }
}
