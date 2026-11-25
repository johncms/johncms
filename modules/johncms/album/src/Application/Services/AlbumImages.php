<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Image\ThumbnailGenerator;
use Johncms\Modules\Album\Application\DTO\AlbumImageFile;
use Johncms\Modules\Album\Application\Exceptions\AlbumPhotoFileMissingException;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Storage\StorageInterface;

final readonly class AlbumImages
{
    public function __construct(
        private AlbumPhotoStorageInterface $storage,
        private ThumbnailGenerator $thumbnails,
    ) {
    }

    public static function url(int $photoId, AlbumImageVariant $variant): string
    {
        return '/album/photo/' . $photoId . '/image/' . $variant->value;
    }

    public function open(AlbumPhoto $photo, AlbumImageVariant $variant): AlbumImageFile
    {
        return $this->storage->withPhotoSource(
            $photo,
            function (StorageInterface $disk, string $diskName, string $path) use ($variant): AlbumImageFile {
                $modified = $disk->lastModified($path);
                $etag = hash('sha256', $diskName . ':' . $path . ':' . $variant->value . ':' . $modified);

                if ($variant === AlbumImageVariant::Original) {
                    $mime = $disk->mimeType($path);
                    if (! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'], true)) {
                        throw new AlbumPhotoFileMissingException();
                    }
                    $size = $disk->size($path);

                    return new AlbumImageFile($disk->readStream($path), $size, $mime, $etag, basename($path));
                }

                [$width, $height] = $variant->bounds();
                $preview = $this->thumbnails->fromDisk(
                    disk: $disk,
                    diskName: $diskName,
                    source: $path,
                    modified: $modified,
                    width: $width,
                    height: $height,
                    crop: $variant !== AlbumImageVariant::Fit,
                );
                $stream = @fopen($preview, 'rb');
                if ($stream === false) {
                    throw new AlbumPhotoFileMissingException();
                }
                $stat = fstat($stream);
                if ($stat === false) {
                    fclose($stream);
                    throw new AlbumPhotoFileMissingException();
                }

                return new AlbumImageFile($stream, $stat['size'], 'image/jpeg', $etag, basename($path));
            }
        );
    }
}
