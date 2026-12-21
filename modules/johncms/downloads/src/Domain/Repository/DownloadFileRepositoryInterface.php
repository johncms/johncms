<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Repository;

use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListSort;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;
use Johncms\Modules\Downloads\Domain\Enums\DownloadTopSort;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Users\User as UserModel;

interface DownloadFileRepositoryInterface
{
    public function countNewFiles(?string $directoryPrefix = null): int;

    /** The files a moderator has not let through yet. */
    public function countAwaitingModeration(): int;

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getNewFiles(int $limit, int $offset, ?string $directoryPrefix = null): Collection;

    public function getTopFiles(DownloadTopSort $sort, int $limit): Collection;

    public function countSearchFiles(string $query, bool $searchInDescription): int;

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getSearchFiles(string $query, bool $searchInDescription, int $limit, int $offset): Collection;

    public function countTopUsers(): int;

    /**
     * @return SupportCollection<int, UserModel>
     */
    public function getTopUsers(int $limit, int $offset): SupportCollection;

    public function countUserFiles(int $userId): int;

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getUserFiles(int $userId, int $limit, int $offset): Collection;

    public function countFavorites(int $userId): int;

    /**
     * @return Collection<int, DownloadFile>
     */
    public function getFavorites(int $userId, int $limit, int $offset): Collection;

    /** Change the number of comments of the file by the delta, never below zero, in one statement. */
    public function changeCommentCount(int $id, int $delta): void;

    public function findFile(int $id): ?DownloadFile;

    public function findFileWithCategory(int $id): ?DownloadFile;

    public function existsByCategoryAndSlug(int $categoryId, string $slug, ?int $excludeFileId = null): bool;

    /**
     * @return Collection<int, DownloadMoreFile> Oldest first.
     */
    public function findAdditionalFiles(int $fileId): Collection;

    /**
     * The files that passed moderation, by the day they were uploaded on each of the days starting at the given second.
     *
     * @return list<int> One number per day, oldest first.
     */
    public function countAddedByDay(int $start, int $days): array;

    /**
     * The files the visitors do not see: those waiting for a moderator and the hidden ones.
     *
     * @return list<int>
     */
    public function getUnpublishedIds(): array;

    /** @return Collection<int, DownloadFile> */
    public function getAwaitingModeration(int $limit, int $offset): Collection;

    /** Publishes a file waiting for a moderator or hidden by one; false if there is nothing to change. */
    public function publishFile(int $id): bool;

    /** Takes a file away from the visitors and out of the queue; false if it is hidden already. */
    public function hideFile(int $id): bool;

    public function approveAllAwaitingFiles(): void;

    /**
     * The files of the list of the panel among these ids, by title; ids of no such file are skipped.
     *
     * @param list<int> $ids
     * @return Collection<int, DownloadFile>
     */
    public function findManyForPanel(array $ids): Collection;

    /**
     * The files of the list of the panel.
     *
     * @param string      $search    Part of the title or of the name on disk, or the id.
     * @param string|null $directory The folder of a section: its files and those of its subsections.
     * @param int         $authorId  The member who uploaded them; 0 for anybody.
     */
    public function countForPanel(string $search, ?string $directory, DownloadFileListStatus $status, int $authorId): int;

    /**
     * @return Collection<int, DownloadFile> In the order asked; files equal by it, the newest first.
     */
    public function getForPanel(
        string $search,
        ?string $directory,
        DownloadFileListStatus $status,
        int $authorId,
        DownloadFileListSort $sort,
        SortDirection $direction,
        int $limit,
        int $offset,
    ): Collection;
}
