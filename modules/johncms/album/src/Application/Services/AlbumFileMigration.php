<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Files\FilePathLockInterface;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;

final readonly class AlbumFileMigration
{
    public function __construct(
        private AlbumPhotoRepositoryInterface $photos,
        private AlbumPhotoStorageInterface $storage,
        private LoggerInterface $logger,
        private FilePathLockInterface $locks,
    ) {
    }

    /** @return array{moved: int, previews: int, missing: int, errors: int, removed: int, orphans: list<string>} */
    public function run(bool $deleteOrphans = false): array
    {
        $report = ['moved' => 0, 'previews' => 0, 'missing' => 0, 'errors' => 0, 'removed' => 0, 'orphans' => []];
        foreach ($this->photos->legacyPhotos(false) as $photo) {
            try {
                $result = $this->locks->synchronized(
                    AlbumPhotoStorageInterface::PRIVATE_DISK,
                    'migration/' . $photo->id,
                    function () use ($photo): string {
                        $current = $this->photos->findById($photo->id);

                        return $current !== null && $current->disk === null ? $this->move($current) : 'unchanged';
                    }
                );
                if ($result === 'missing') {
                    ++$report['missing'];
                } elseif ($result === 'preview' || $result === 'moved') {
                    ++$report['moved'];
                    $report['previews'] += (int) ($result === 'preview');
                }
            } catch (StorageException $failure) {
                ++$report['errors'];
                $this->logFailure($photo->id, $failure);
            }
        }
        foreach ($this->photos->legacyPhotos(true) as $photo) {
            try {
                $original = $this->oldName($photo);
                $report['removed'] += $this->cleanLegacy($photo->user_id, [$original, $photo->tmb_name]);
                $this->photos->clearMigrationMarker($photo);
            } catch (StorageException $failure) {
                ++$report['errors'];
                $this->logFailure($photo->id, $failure);
            }
        }

        try {
            $pending = [];
            foreach ($this->photos->legacyPhotos(true) as $photo) {
                $pending[$photo->user_id][$photo->tmb_name] = true;
                $prefix = $photo->id . '-';
                if (str_starts_with($photo->img_name, $prefix)) {
                    $pending[$photo->user_id][substr($photo->img_name, strlen($prefix))] = true;
                }
            }
            foreach ($this->storage->legacyFiles() as $file) {
                if (isset($pending[$file['owner']][$file['name']]) || $this->photos->fileIsReferenced($file['owner'], $file['name'])) {
                    continue;
                }
                $report['orphans'][] = $file['path'];
                if ($deleteOrphans) {
                    $this->storage->delete($file['owner'], $file['name']);
                }
            }
        } catch (StorageException $failure) {
            ++$report['errors'];
            $this->logger->error('Could not inspect remaining files on the old album disk.', ['exception' => $failure]);
        }

        return $report;
    }

    /** @return array{legacy: int, cleanup: int, hasFiles: bool} */
    public function status(): array
    {
        $pending = $this->photos->countLegacyPhotos(false);
        $cleanup = $this->photos->countLegacyPhotos(true);
        $hasFiles = false;
        foreach ($this->photos->legacyPhotos(false) as $photo) {
            if ($this->findSource($photo) !== null) {
                $hasFiles = true;
                break;
            }
        }

        return ['legacy' => $pending, 'cleanup' => $cleanup, 'hasFiles' => $hasFiles];
    }

    /** Photos whose files are lost are not counted: no run can move them. */
    public function isNeeded(): bool
    {
        $state = $this->status();

        return $state['hasFiles'] || $state['cleanup'] > 0;
    }

    private function move(AlbumPhoto $photo): string
    {
        $source = $this->findSource($photo);
        if ($source === null) {
            return 'missing';
        }

        $original = $photo->img_name !== '' ? $photo->img_name : $source;
        $name = self::migratedName($photo->id, $original);
        $marker = $photo->tmb_name !== '' ? $photo->tmb_name : $original;
        [$width, $height] = $this->storage->copyFromLegacy($photo->user_id, $source, $name);
        if (! $this->photos->markMigrated($photo, $name, $marker, $width, $height)) {
            $current = $this->photos->findById($photo->id);
            if ($current === null || $current->img_name !== $name || $current->disk !== AlbumPhotoStorageInterface::PRIVATE_DISK) {
                $this->storage->delete($photo->user_id, $name, AlbumPhotoStorageInterface::PRIVATE_DISK);
            }

            return 'unchanged';
        }

        return $source === $photo->img_name ? 'moved' : 'preview';
    }

    private function findSource(AlbumPhoto $photo): ?string
    {
        foreach ([$photo->img_name, $photo->tmb_name] as $name) {
            if ($this->storage->exists($photo->user_id, $name)) {
                return $name;
            }
        }

        return null;
    }

    /** @param list<string> $names */
    private function cleanLegacy(int $owner, array $names): int
    {
        $removed = 0;
        foreach (array_unique($names) as $name) {
            if (! $this->photos->fileIsReferenced($owner, $name) && $this->storage->exists($owner, $name)) {
                $this->storage->delete($owner, $name);
                ++$removed;
            }
        }

        return $removed;
    }

    public static function migratedName(int $photoId, string $oldName): string
    {
        return $photoId . '-' . basename(str_replace('\\', '/', $oldName));
    }

    public function oldName(AlbumPhoto $photo): string
    {
        $prefix = $photo->id . '-';
        if (! str_starts_with($photo->img_name, $prefix)) {
            throw new StorageException('The album photo does not have a migrated file name.');
        }

        return substr($photo->img_name, strlen($prefix));
    }

    private function logFailure(int $photoId, StorageException $failure): void
    {
        $this->logger->error('Could not migrate an album image.', ['photo_id' => $photoId, 'exception' => $failure]);
    }
}
