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

        $target = $this->freeName($directory, $fileId);

        try {
            $this->imageProcessor->saveScaledDown($picturePath, $target, self::WIDTH, self::HEIGHT);
        } catch (ImageProcessingException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * The first screenshot is named by the file, the next ones by the time they came. Several
     * pictures come in the same second, so a number follows the time then; the screenshots are
     * listed by name, and the number keeps them in the order they were sent.
     */
    private function freeName(string $directory, int $fileId): string
    {
        $target = $directory . \DS . $fileId . '.png';
        if (! file_exists($target)) {
            return $target;
        }

        $stem = $directory . \DS . time() . '_' . $fileId;
        $target = $stem . '.png';
        for ($number = 2; file_exists($target); $number++) {
            $target = sprintf('%s_%02d.png', $stem, $number);
        }

        return $target;
    }
}
