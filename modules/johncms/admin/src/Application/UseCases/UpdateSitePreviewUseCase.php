<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Admin\Domain\Enums\SitePreviewProblem;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Exceptions\SitePreviewException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;
use Johncms\Modules\Admin\Domain\Services\SiteLogoStorageInterface;
use Johncms\Storage\StorageException;

/**
 * Sets the picture a link to the site is shown with, for the pages without one of their own.
 *
 * The address goes to the `og_image` setting, which could be filled in by hand before; the path
 * beside it says that the file is ours and may be deleted.
 */
final readonly class UpdateSitePreviewUseCase
{
    public const int MAX_BYTES = 5 * 1024 * 1024;
    public const int WIDTH = 1200;
    public const int HEIGHT = 630;
    public const int MIN_WIDTH = 600;
    public const int MIN_HEIGHT = 315;

    /** A messenger skips a heavy picture, so it is a JPEG of a moderate quality. */
    private const int QUALITY = 85;

    private const array TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct(
        private SystemConfigRepositoryInterface $configRepository,
        private SiteLogoStorageInterface $pictures,
        private ImageProcessorInterface $imageProcessor,
    ) {
    }

    /**
     * @throws SitePreviewException
     * @throws ConfigWriteException
     */
    public function upload(UploadedFileDTO $upload): void
    {
        $this->check($upload);

        try {
            $path = $this->pictures->store(
                fn(string $target) => $this->imageProcessor->saveCroppedDown(
                    source: $upload->tmpPath,
                    target: $target,
                    width: self::WIDTH,
                    height: self::HEIGHT,
                    quality: self::QUALITY,
                ),
                'jpg',
                'preview'
            );
        } catch (ImageProcessingException | StorageException $exception) {
            throw new SitePreviewException(SitePreviewProblem::NotProcessed, $exception);
        }

        try {
            $previous = $this->save($path, $this->pictures->url($path));
        } catch (ConfigWriteException $exception) {
            $this->pictures->delete($path);
            throw $exception;
        }

        $this->pictures->delete($previous);
    }

    /**
     * @throws ConfigWriteException
     */
    public function remove(): void
    {
        $this->pictures->delete($this->save('', ''));
    }

    /**
     * @throws SitePreviewException
     */
    private function check(UploadedFileDTO $upload): void
    {
        if (! $upload->isValid() || ! is_file($upload->tmpPath)) {
            throw new SitePreviewException(SitePreviewProblem::NotUploaded);
        }

        if (filesize($upload->tmpPath) > self::MAX_BYTES) {
            throw new SitePreviewException(SitePreviewProblem::TooLarge);
        }

        // The contents decide, not the name or the type the browser reported.
        $image = @getimagesize($upload->tmpPath);
        if ($image === false || ! in_array($image['mime'], self::TYPES, true)) {
            throw new SitePreviewException(SitePreviewProblem::NotAPicture);
        }

        if ($image[0] < self::MIN_WIDTH || $image[1] < self::MIN_HEIGHT) {
            throw new SitePreviewException(SitePreviewProblem::TooSmall);
        }
    }

    /**
     * @return string Path of the picture the settings held before.
     * @throws ConfigWriteException
     */
    private function save(string $path, string $url): string
    {
        $config = $this->configRepository->getJohncms();
        $previous = (string) ($config['og_image_path'] ?? '');

        $config['og_image_path'] = $path;
        $config['og_image'] = $url;
        $this->configRepository->saveJohncms($config);

        return $previous;
    }
}
