<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Users;

use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;

/**
 * The two pictures a user has: the avatar next to every message, and the photo of the profile.
 *
 * Where they live used to be spelled out in six places — the profile module wrote them, the
 * Twig runtime built the URL of one, a mutator of the user model built the URLs of the other —
 * each with its own `UPLOAD_PATH . 'users/…'`. One of them getting the name wrong meant an
 * avatar that uploads and never appears, and moving the pictures anywhere meant finding all six.
 */
final readonly class UserImages
{
    public function __construct(
        private StorageInterface $storage,
    ) {
    }

    public function hasAvatar(int $userId): bool
    {
        return $userId > 0 && $this->storedAvatarPath($userId) !== null;
    }

    /**
     * Address of the avatar, or an empty string when the user has none.
     *
     * Carries the time it was written: an avatar is replaced under the same name, and browsers
     * would otherwise keep showing the old one.
     */
    public function avatarUrl(int $userId): string
    {
        $path = $userId > 0 ? $this->storedAvatarPath($userId) : null;
        if ($path === null) {
            return '';
        }

        return $this->storage->url($path) . '?v=' . $this->storage->lastModified($path);
    }

    /**
     * @param callable(string): void $generate Writes the avatar to the path it is given, a WebP picture.
     * @throws StorageException
     * @throws \Throwable Whatever the handler throws.
     */
    public function storeAvatar(int $userId, callable $generate): void
    {
        $this->storage->storeGenerated($this->avatarPath($userId), $generate);
        // Only once the new one is in place: a failure leaves the user with the avatar they had.
        $this->storage->delete($this->legacyAvatarPath($userId));
    }

    public function deleteAvatar(int $userId): void
    {
        $this->storage->delete($this->avatarPath($userId));
        $this->storage->delete($this->legacyAvatarPath($userId));
    }

    public function hasPhoto(int $userId): bool
    {
        return $userId > 0 && $this->storage->exists($this->photoPreviewPath($userId));
    }

    public function photoUrl(int $userId): string
    {
        return $this->storage->url($this->photoPath($userId));
    }

    public function photoPreviewUrl(int $userId): string
    {
        return $this->storage->url($this->photoPreviewPath($userId));
    }

    /**
     * @param callable(string): void $generate Writes the full-size photo to the path it is given.
     * @param callable(string): void $generatePreview Writes the preview to the path it is given.
     * @throws StorageException
     * @throws \Throwable Whatever the handlers throw.
     */
    public function storePhoto(int $userId, callable $generate, callable $generatePreview): void
    {
        $directory = sys_get_temp_dir() . '/johncms-profile-' . bin2hex(random_bytes(12));
        if (! mkdir($directory, 0700)) {
            throw new StorageException('Could not prepare temporary profile images.');
        }

        $photo = $directory . '/original.jpg';
        $preview = $directory . '/preview.jpg';
        try {
            $generate($photo);
            $generatePreview($preview);
            $this->replacePhoto($userId, $photo, $preview);
        } finally {
            if (is_file($photo)) {
                unlink($photo);
            }
            if (is_file($preview)) {
                unlink($preview);
            }
            rmdir($directory);
        }
    }

    private function replacePhoto(int $userId, string $photo, string $preview): void
    {
        $paths = [$this->photoPath($userId), $this->photoPreviewPath($userId)];
        $previous = array_map(
            fn (string $path): ?string => $this->storage->exists($path) ? $this->storage->read($path) : null,
            $paths
        );

        try {
            $this->storage->storeFile($paths[0], $photo);
            $this->storage->storeFile($paths[1], $preview);
        } catch (StorageException $failure) {
            $restoreFailure = null;
            foreach ($paths as $index => $path) {
                try {
                    if ($previous[$index] === null) {
                        $this->storage->delete($path);
                    } else {
                        $this->storage->store($path, $previous[$index]);
                    }
                } catch (StorageException $exception) {
                    $restoreFailure ??= $exception;
                }
            }
            if ($restoreFailure !== null) {
                throw new StorageException(message: 'Could not restore the previous profile photo: ' . $restoreFailure->getMessage(), previous: $failure);
            }

            throw $failure;
        }
    }

    public function deletePhoto(int $userId): void
    {
        $this->storage->delete($this->photoPath($userId));
        $this->storage->delete($this->photoPreviewPath($userId));
    }

    private function storedAvatarPath(int $userId): ?string
    {
        foreach ([$this->avatarPath($userId), $this->legacyAvatarPath($userId)] as $path) {
            if ($this->storage->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function avatarPath(int $userId): string
    {
        return 'users/avatar/' . $userId . '.webp';
    }

    /** Avatars were PNG files before: one stays as it is until its user replaces it. */
    private function legacyAvatarPath(int $userId): string
    {
        return 'users/avatar/' . $userId . '.png';
    }

    private function photoPath(int $userId): string
    {
        return 'users/photo/' . $userId . '.jpg';
    }

    private function photoPreviewPath(int $userId): string
    {
        return 'users/photo/' . $userId . '_small.jpg';
    }
}
