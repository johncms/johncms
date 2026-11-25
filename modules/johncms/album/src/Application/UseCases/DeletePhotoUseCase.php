<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\UseCases;

use Johncms\Comments\Application\CommentsService;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Album\Application\Comments\AlbumCommentSubject;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumVoteRepositoryInterface;
use Johncms\Modules\Album\Application\Services\AlbumPhotoStorageInterface;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;

final readonly class DeletePhotoUseCase
{
    public function __construct(
        private AlbumPhotoRepositoryInterface $photoRepository,
        private AlbumVoteRepositoryInterface $voteRepository,
        private CommentsService $comments,
        private AlbumPhotoStorageInterface $storage,
        private RecentPublicPhotos $recentPhotos,
        private TransactionManagerInterface $transactions,
        private LoggerInterface $logger,
    ) {
    }

    public function execute(AlbumPhoto $photo): void
    {
        $this->transactions->run(function () use ($photo): void {
            $locked = $this->photoRepository->lockById($photo->id);
            if ($locked !== null) {
                $this->deletePhotos([$locked]);
            }
        });
    }

    public function forAlbum(int $albumId): void
    {
        $this->transactions->run(function () use ($albumId): void {
            $this->deletePhotos($this->photoRepository->lockByAlbum($albumId)->values()->all());
        });
    }

    /** @param list<AlbumPhoto> $photos */
    private function deletePhotos(array $photos): void
    {
        if ($photos === []) {
            return;
        }

        $ids = array_map(static fn (AlbumPhoto $photo): int => $photo->id, $photos);
        $this->voteRepository->deleteByPhotoIds($ids);
        $this->comments->deleteForSubjects(AlbumCommentSubject::TYPE, $ids);
        $this->photoRepository->deleteInteractions($ids);
        $this->photoRepository->deleteByIds($ids);
        $this->transactions->afterCommit(function () use ($photos): void {
            $this->deleteFiles($photos);
            $this->recentPhotos->invalidate();
        });
    }

    /** @param list<AlbumPhoto> $photos */
    private function deleteFiles(array $photos): void
    {
        foreach ($photos as $photo) {
            foreach (array_unique([$photo->img_name, $photo->tmb_name]) as $name) {
                if ($name === '' || $this->photoRepository->fileIsReferenced($photo->user_id, $name)) {
                    continue;
                }
                try {
                    $this->storage->delete($photo->user_id, $name);
                } catch (StorageException $exception) {
                    $this->logger->error('Album photo file could not be removed.', [
                        'photo_id'   => $photo->id,
                        'exception' => $exception,
                    ]);
                }
            }
        }
    }
}
