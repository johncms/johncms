<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Storage\StorageInterface;

interface AlbumPhotoStorageInterface
{
    public const string PRIVATE_DISK = 'albums';

    public function exists(int $userId, string $name, ?string $disk = null): bool;

    /**
     * @template T
     * @param callable(StorageInterface, string, string): T $read Receives the disk, its name and the path.
     * @return T
     */
    public function withPhotoSource(AlbumPhoto $photo, callable $read): mixed;

    /** @param callable(string): void $generate */
    public function store(int $userId, string $name, callable $generate, ?string $disk = null): void;

    public function delete(int $userId, string $name, ?string $disk = null): void;

    /** @return array{?int, ?int} Dimensions of the copied image, if it can be read. */
    public function copyFromLegacy(int $userId, string $source, string $destination): array;

    /** @return iterable<array{owner: int, name: string, path: string}> */
    public function legacyFiles(): iterable;
}
