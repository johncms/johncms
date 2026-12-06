<?php

declare(strict_types=1);

namespace Tests\Support;

use Intervention\Image\AnimationFactory;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;

/**
 * Animated GIFs for the tests of what stores a picture: GD writes a single frame, so the frames
 * are put together by the imaging library. The code under test reaches it only through
 * ImageProcessorInterface; a test may use it to make and read its pictures.
 */
final class AnimatedGif
{
    /**
     * Writes an animation of flat frames, each of another colour, to the path.
     */
    public static function write(string $path, int $width, int $height, int $frames): void
    {
        $manager = new ImageManager(GdDriver::class);
        $manager->createImage($width, $height, static function (AnimationFactory $animation) use ($width, $height, $frames): void {
            for ($frame = 0; $frame < $frames; $frame++) {
                $image = imagecreatetruecolor($width, $height);
                imagefill($image, 0, 0, (int) imagecolorallocate($image, 40 * $frame % 256, 160, 90));
                ob_start();
                imagegif($image);
                $animation->add((string) ob_get_clean(), 0.2);
            }
        })->save($path);
    }

    /** The number of frames of a picture: 1 for one that does not animate. */
    public static function frames(string $path): int
    {
        return count((new ImageManager(GdDriver::class, decodeAnimation: true))->decodePath($path));
    }
}
