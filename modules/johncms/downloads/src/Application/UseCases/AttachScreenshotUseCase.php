<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;

/** Adds a screenshot to a file: the picture is scaled down and kept as PNG in the folder of the file. */
final readonly class AttachScreenshotUseCase
{
    private const int WIDTH = 1920;
    private const int HEIGHT = 1080;

    public function __construct(
        private ImageProcessorInterface $imageProcessor,
    ) {
    }

    /**
     * @return string|null Why the screenshot was not attached; null when it was.
     */
    public function execute(int $fileId, string $picturePath): ?string
    {
        $directory = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS . $fileId;
        if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
            return __('Screenshot not attached');
        }

        $target = $directory . \DS . $fileId . '.png';
        if (file_exists($target)) {
            $target = $directory . \DS . time() . '_' . $fileId . '.png';
        }

        try {
            $this->imageProcessor->saveScaledDown($picturePath, $target, self::WIDTH, self::HEIGHT);
        } catch (ImageProcessingException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
