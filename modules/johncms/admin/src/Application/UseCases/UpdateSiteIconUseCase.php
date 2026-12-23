<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Admin\Domain\Enums\SiteIconProblem;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Exceptions\SiteIconException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;
use Johncms\Modules\Admin\Domain\Services\SiteIconStorageInterface;
use Johncms\Security\SvgSanitizerInterface;
use Johncms\Storage\StorageException;
use Johncms\View\SiteIcon\SiteIconFile;

/**
 * Puts an icon of the site in place of the one of the theme, or takes it away again.
 *
 * One picture gives every size a browser, a phone and a search engine ask for. The SVG goes
 * beside it and never instead of it: GD cannot draw one, and Google does not take it.
 */
final readonly class UpdateSiteIconUseCase
{
    public const int MAX_BYTES = 2 * 1024 * 1024;
    public const int SVG_MAX_BYTES = 256 * 1024;
    public const int MIN_SIDE = 512;

    private const string BACKGROUND = 'ffffff';

    private const array TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __construct(
        private SystemConfigRepositoryInterface $configRepository,
        private SiteIconStorageInterface $icons,
        private ImageProcessorInterface $imageProcessor,
        private SvgSanitizerInterface $svgSanitizer,
    ) {
    }

    /**
     * Either file may be left out. Both are checked before anything is stored, so a refused SVG
     * does not leave half of the change behind.
     *
     * @throws SiteIconException
     * @throws ConfigWriteException
     */
    public function upload(?UploadedFileDTO $picture, ?UploadedFileDTO $svg): void
    {
        if ($picture === null && $svg === null) {
            return;
        }

        $config = $this->configRepository->getJohncms();
        $previousSet = (string) ($config['site_icon']['path'] ?? '');
        $previousSvg = (string) ($config['site_icon_svg'] ?? '');

        if ($picture !== null) {
            $this->checkPicture($picture);
        } elseif ($previousSet === '') {
            throw new SiteIconException(SiteIconProblem::SvgWithoutPicture);
        }
        $drawing = $svg === null ? null : $this->readSvg($svg);

        $newSet = '';
        $newSvg = '';
        try {
            if ($picture !== null) {
                $newSet = $this->icons->storeSet(fn(SiteIconFile $file, string $target) => $this->draw($picture->tmpPath, $file, $target));
                $config['site_icon'] = ['path' => $newSet, 'urls' => $this->icons->urls($newSet)];
            }
            if ($drawing !== null) {
                $newSvg = $this->icons->storeSvg($drawing);
                $config['site_icon_svg'] = $newSvg;
                $config['site_icon_svg_url'] = $this->icons->url($newSvg);
            }
            $this->configRepository->saveJohncms($config);
        } catch (ImageProcessingException | StorageException | ConfigWriteException $exception) {
            $this->icons->deleteSet($newSet);
            $this->icons->deleteSvg($newSvg);

            throw $exception instanceof ConfigWriteException
                ? $exception
                : new SiteIconException(SiteIconProblem::NotProcessed, $exception);
        }

        if ($newSet !== '') {
            $this->icons->deleteSet($previousSet);
        }
        if ($newSvg !== '') {
            $this->icons->deleteSvg($previousSvg);
        }
    }

    /**
     * Takes away the picture and the SVG together: one without the other is not an icon.
     *
     * @throws ConfigWriteException
     */
    public function remove(): void
    {
        $config = $this->configRepository->getJohncms();
        $previousSet = (string) ($config['site_icon']['path'] ?? '');
        $previousSvg = (string) ($config['site_icon_svg'] ?? '');

        $config['site_icon'] = [];
        $config['site_icon_svg'] = '';
        $config['site_icon_svg_url'] = '';
        $this->configRepository->saveJohncms($config);

        $this->icons->deleteSet($previousSet);
        $this->icons->deleteSvg($previousSvg);
    }

    /**
     * @throws ConfigWriteException
     */
    public function removeSvg(): void
    {
        $config = $this->configRepository->getJohncms();
        $previousSvg = (string) ($config['site_icon_svg'] ?? '');

        $config['site_icon_svg'] = '';
        $config['site_icon_svg_url'] = '';
        $this->configRepository->saveJohncms($config);

        $this->icons->deleteSvg($previousSvg);
    }

    /**
     * @throws ImageProcessingException
     */
    private function draw(string $source, SiteIconFile $file, string $target): void
    {
        $side = $file->side();
        $margin = $file->margin();

        if ($margin === null) {
            $this->imageProcessor->savePadded($source, $target, $side, $side, ImageProcessorInterface::TRANSPARENT);

            return;
        }

        $this->imageProcessor->saveOnBackground($source, $target, $side, $side, self::BACKGROUND, $margin);
    }

    /**
     * @throws SiteIconException
     */
    private function checkPicture(UploadedFileDTO $upload): void
    {
        $this->checkArrived($upload, self::MAX_BYTES, SiteIconProblem::TooLarge);

        // The contents decide, not the name or the type the browser reported.
        $image = @getimagesize($upload->tmpPath);
        if ($image === false || ! in_array($image['mime'], self::TYPES, true)) {
            throw new SiteIconException(SiteIconProblem::NotAPicture);
        }

        if (min($image[0], $image[1]) < self::MIN_SIDE) {
            throw new SiteIconException(SiteIconProblem::TooSmall);
        }
    }

    /**
     * @throws SiteIconException
     */
    private function readSvg(UploadedFileDTO $upload): string
    {
        $this->checkArrived($upload, self::SVG_MAX_BYTES, SiteIconProblem::SvgTooLarge);

        return $this->svgSanitizer->sanitize((string) file_get_contents($upload->tmpPath))
            ?? throw new SiteIconException(SiteIconProblem::NotSvg);
    }

    /**
     * @throws SiteIconException
     */
    private function checkArrived(UploadedFileDTO $upload, int $maxBytes, SiteIconProblem $tooLarge): void
    {
        if (! $upload->isValid() || ! is_file($upload->tmpPath)) {
            throw new SiteIconException(SiteIconProblem::NotUploaded);
        }

        if (filesize($upload->tmpPath) > $maxBytes) {
            throw new SiteIconException($tooLarge);
        }
    }
}
