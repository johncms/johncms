<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Storage\StorageInterface;

interface AlbumPhotoStorageInterface
{
    public function exists(int $userId, string $name): bool;

    public function url(int $userId, string $name): string;

    /**
     * @template T
     * @param callable(StorageInterface, string, string): T $read Receives the disk, its name and the path.
     * @return T
     */
    public function withPhotoSource(AlbumPhoto $photo, callable $read): mixed;

    /** @param callable(string): void $generate */
    public function store(int $userId, string $name, callable $generate): void;

    public function delete(int $userId, string $name): void;

    /**
     * @template T
     * @param callable(string): T $handle
     * @return T
     */
    public function withLocalCopy(int $userId, string $name, callable $handle): mixed;
}
