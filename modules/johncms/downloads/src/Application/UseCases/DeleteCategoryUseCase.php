<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Downloads\Application\Comments\DownloadsCommentSubject;
use Johncms\Modules\Downloads\Application\Exceptions\CategoryDeletionException;
use Johncms\Modules\Downloads\Domain\Services\ScreenService;
use Johncms\Modules\Downloads\Domain\Models\DownloadBookmark;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;

/**
 * Deletes a category with every file in it, the ones waiting for a moderator too. A category with
 * subcategories is not deleted: they go first.
 */
final readonly class DeleteCategoryUseCase
{
    public function __construct(
        private CommentsService $comments,
        private DownloadCategoryRepositoryInterface $categories,
    ) {
    }

    /**
     * @throws CategoryDeletionException
     */
    public function execute(DownloadCategory $category): void
    {
        if ($this->categories->countChildren($category->id) > 0) {
            throw new CategoryDeletionException(__('Before removing, delete subdirectories'));
        }

        DownloadFile::query()->where('refid', $category->id)->each(function (DownloadFile $file): void {
            foreach (ScreenService::getScreens($file->id) as $screen) {
                @unlink($screen['path']);
            }
            @rmdir(\UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $file->id);

            DownloadMoreFile::query()->where('refid', $file->id)->each(function (DownloadMoreFile $more) use ($file): void {
                @unlink($file->dir . '/' . $more->name);
            });
            DownloadMoreFile::query()->where('refid', $file->id)->delete();

            $this->comments->deleteForSubjects(DownloadsCommentSubject::TYPE, [$file->id]);
            DownloadBookmark::query()->where('file_id', $file->id)->delete();

            @unlink($file->dir . '/' . $file->name);
        });

        DownloadFile::query()->where('refid', $category->id)->delete();

        $dir = $category->dir;
        $category->delete();
        @rmdir($dir);
    }
}
