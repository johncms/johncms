<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Admin\Domain\Enums\SiteLogoProblem;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Exceptions\SiteLogoException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;
use Johncms\Modules\Admin\Domain\Services\SiteLogoStorageInterface;
use Johncms\Storage\StorageException;

/**
 * Puts a logo in place of the first letter of the site name, or takes it away again.
 *
 * The upload is drawn anew as a PNG no bigger than SIDE pixels: whatever the file carried
 * besides the picture does not survive, and the header never loads more than it shows.
 */
final readonly class UpdateSiteLogoUseCase
{
    public const int MAX_BYTES = 2 * 1024 * 1024;

    /** The mark is 32 CSS pixels wide; this keeps it sharp on a screen of four times the density. */
    private const int SIDE = 128;

    private const array TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    public function __construct(
        private SystemConfigRepositoryInterface $configRepository,
        private SiteLogoStorageInterface $logos,
        private ImageProcessorInterface $imageProcessor,
    ) {
    }

    /**
     * @throws SiteLogoException
     * @throws ConfigWriteException
     */
    public function upload(UploadedFileDTO $upload): void
    {
        $type = $this->check($upload);

        try {
            // A GIF stays a GIF, with its animation; anything else is redrawn as a PNG.
            $path = $type === 'image/gif'
                ? $this->logos->store(
                    fn(string $target) => $this->imageProcessor->saveScaledDownAnimated($upload->tmpPath, $target, self::SIDE, self::SIDE),
                    'gif'
                )
                : $this->logos->store(
                    fn(string $target) => $this->imageProcessor->saveScaledDown($upload->tmpPath, $target, self::SIDE, self::SIDE),
                    'png'
                );
        } catch (ImageProcessingException | StorageException $exception) {
            throw new SiteLogoException(SiteLogoProblem::NotProcessed, $exception);
        }

        try {
            $previous = $this->save($path, $this->logos->url($path));
        } catch (ConfigWriteException $exception) {
            $this->logos->delete($path);
            throw $exception;
        }

        if ($previous !== '') {
            $this->logos->delete($previous);
        }
    }

    /**
     * @throws ConfigWriteException
     */
    public function remove(): void
    {
        $previous = $this->save('', '');

        if ($previous !== '') {
            $this->logos->delete($previous);
        }
    }

    /**
     * @return string The type of the picture, read from its contents.
     * @throws SiteLogoException
     */
    private function check(UploadedFileDTO $upload): string
    {
        if (! $upload->isValid() || ! is_file($upload->tmpPath)) {
            throw new SiteLogoException(SiteLogoProblem::NotUploaded);
        }

        if (filesize($upload->tmpPath) > self::MAX_BYTES) {
            throw new SiteLogoException(SiteLogoProblem::TooLarge);
        }

        // The contents decide, not the name or the type the browser reported.
        $image = @getimagesize($upload->tmpPath);
        if ($image === false || ! in_array($image['mime'], self::TYPES, true)) {
            throw new SiteLogoException(SiteLogoProblem::NotAPicture);
        }

        return $image['mime'];
    }

    /**
     * @return string Path of the logo the settings held before.
     * @throws ConfigWriteException
     */
    private function save(string $path, string $url): string
    {
        $config = $this->configRepository->getJohncms();
        $previous = (string) ($config['site_logo'] ?? '');

        $config['site_logo'] = $path;
        $config['site_logo_url'] = $url;
        $this->configRepository->saveJohncms($config);

        return $previous;
    }
}
