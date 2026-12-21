<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Downloads\Application\Comments\DownloadsCommentSubject;
use Johncms\Modules\Downloads\Domain\Models\DownloadBookmark;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;

/**
 * Deletes the records of the files and folders missing on disk, in the whole downloads, with their
 * comments and bookmarks; two records of one file or folder keep the older. Then the totals of the
 * categories are counted again.
 */
final readonly class CleanMissingDownloadsUseCase
{
    public function __construct(
        private CommentsService $comments,
    ) {
    }

    public function execute(): void
    {
        $seenRealFiles = [];
        // each() walks the records by id, so the first of two records of one file is the one kept.
        DownloadFile::query()->each(function (DownloadFile $file) use (&$seenRealFiles): void {
            $realFile = realpath($file->dir . '/' . $file->name);
            $isDuplicate = $realFile !== false && isset($seenRealFiles[$realFile]);

            if ($realFile === false || ! file_exists($realFile) || $isDuplicate) {
                DownloadMoreFile::query()->where('refid', $file->id)->each(function (DownloadMoreFile $more) use ($file): void {
                    @unlink($file->dir . '/' . $more->name);
                });
                DownloadMoreFile::query()->where('refid', $file->id)->delete();
                DownloadBookmark::query()->where('file_id', $file->id)->delete();
                $this->comments->deleteForSubjects(DownloadsCommentSubject::TYPE, [$file->id]);
                $file->delete();
                return;
            }

            $seenRealFiles[$realFile] = true;
        });

        DownloadMoreFile::query()->each(function (DownloadMoreFile $more): void {
            $parentFile = DownloadFile::query()->find($more->refid);
            if ($parentFile === null) {
                $more->delete();
                return;
            }
            $realFile = realpath($parentFile->dir . '/' . $more->name);
            if ($realFile === false || ! file_exists($realFile)) {
                $more->delete();
            }
        });

        $seenRealDirs = [];
        DownloadCategory::query()->each(function (DownloadCategory $category) use (&$seenRealDirs): void {
            $realDir = realpath($category->dir);
            $isDuplicate = $realDir !== false && isset($seenRealDirs[$realDir]);

            if ($realDir === false || ! is_dir($realDir) || $isDuplicate) {
                $this->deleteCategoryFiles($category->id);
                $category->delete();
                return;
            }

            $seenRealDirs[$realDir] = true;
        });

        DownloadCategory::query()->each(function (DownloadCategory $category): void {
            $count = DownloadFile::query()->where(DownloadFile::PUBLISHED)->where('dir', 'like', $category->dir . '%')->count();
            $category->update(['total' => $count]);
        });
    }

    private function deleteCategoryFiles(int $categoryId): void
    {
        $fileIds = DownloadFile::query()->where('refid', $categoryId)->pluck('id')->all();
        if (! empty($fileIds)) {
            DownloadBookmark::query()->whereIn('file_id', $fileIds)->delete();
            $this->comments->deleteForSubjects(DownloadsCommentSubject::TYPE, array_map('intval', $fileIds));
            DownloadMoreFile::query()->whereIn('refid', $fileIds)->delete();
        }
        DownloadFile::query()->where('refid', $categoryId)->delete();
    }
}
