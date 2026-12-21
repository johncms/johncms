---
source: 69c88de91c
description: How to resize, crop, and cache previews of uploaded images
---

# Image processing

An avatar, profile photo, file screenshot, or album image is uploaded by a visitor. It should not be stored as-is: a phone can send a 12-megapixel image that breaks a list layout and takes up disk space. The **image processing service** handles resizing, cropping, conversion, and watermarks.

## The main rule

**Use `Johncms\Image\ImageProcessorInterface`, not the library directly.**

The implementation uses [Intervention Image](https://image.intervention.io/), but its name should appear nowhere except in the single `InterventionImageProcessor` implementation. This way, upgrading to a new major library version requires changing one file, not every place that saves an image.

::: info
This is the same approach as with the [HTML sanitizer](html-sanitizer.md): the calling code says **what** it needs, while how it is done is an implementation detail.
:::

## How to use it

Inject the interface through the constructor:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\MyModule\Application\Exceptions\CoverUploadException;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;

final readonly class UploadCoverUseCase
{
    private const int COVER_WIDTH = 800;
    private const int COVER_HEIGHT = 600;

    public function __construct(
        private ImageProcessorInterface $imageProcessor,
        private StorageInterface $storage,
    ) {
    }

    public function execute(int $id, UploadedFileDTO $file): void
    {
        try {
            $this->storage->storeGenerated(
                'covers/' . $id . '.jpg',
                fn(string $target) => $this->imageProcessor->saveScaledDown(
                    $file->tmpPath,
                    $target,
                    self::COVER_WIDTH,
                    self::COVER_HEIGHT
                )
            );
        } catch (ImageProcessingException | StorageException $exception) {
            throw new CoverUploadException($exception->getMessage());
        }
    }
}
```

The source and target are **file paths**: the upload is already on disk (`UploadedFileDTO::$tmpPath`), and the result is needed on disk too. The methods do not return anything; they write a file.

Save the finished image to [storage](storage.md), not to a path assembled from `UPLOAD_PATH`. `storeGenerated()` gives the processor a temporary path, stores what it writes, and cleans up afterwards. This creates directories as needed, applies permissions from the configuration, and lets you move images to cloud storage without changing the code.

### General rules

These rules apply to every service method.

**The format comes from the target file extension.** Saving to `avatar.png` produces PNG, and `photo.jpg` produces JPEG, regardless of what the visitor uploaded.

**Quality** is the last argument, a number from 0 to 100, defaulting to 100. It affects only lossy formats (JPEG, WebP); it has no effect on PNG.

**The service does not create the target directory.** If it does not exist, the call throws `ImageProcessingException`. When writing through `storeGenerated()`, the [disk](storage.md) creates missing directories for you.

### Available operations

#### Fit within bounds

| Method | Description |
|---|---|
| `saveScaledDown($source, $target, ?$width, ?$height, $quality)` | Fits the image within the given bounds while preserving its proportions. It does **not** enlarge an image smaller than the bounds. |
| `saveConverted($source, $target, $quality)` | Keeps the original dimensions and converts the image to another format. |

The dimensions in `saveScaledDown()` are optional: `null` means “unbounded.” To resize by width only, pass only the width:

```php
$this->imageProcessor->saveScaledDown($source, $target, 240);
```

::: danger
If a file must be saved with a fixed extension, do not copy it with `copy()`. Use `saveConverted()`; otherwise, a `.png` file will contain JPEG data:

```php
// Wrong: .png name, JPEG content
copy($source, $dir . 'orig.png');

// Correct
$this->imageProcessor->saveConverted($source, $dir . 'orig.png');
```
:::

#### Make an exact size

When an image must fill a fixed-size frame, such as a grid tile, cover, or catalogue card, the source almost never has the same proportions. The methods differ in what they sacrifice to fit it.

| Method | Description | Sacrifice |
|---|---|---|
| `saveCropped($source, $target, $width, $height, $position, $quality)` | Fills the frame and crops the excess at the edges | Image edges |
| `saveCroppedDown($source, $target, $width, $height, $position, $quality)` | The same, but never enlarges a small image: the result has the proportions of the frame and is no larger than it | Image edges |
| `savePadded($source, $target, $width, $height, $background, $quality)` | Fits the whole image and fills the remaining area with a background | Margins on two sides |
| `saveBlurredThumbnail($source, $target, $width, $height, $quality)` | Fills the frame with a blurred copy, then places a smaller copy in the center | Nothing, but the background is blurred |
| `saveStretched($source, $target, $width, $height, $quality)` | Stretches the image to fit the frame | **Proportions** — the image is distorted |

```php
// Square cover: crop the excess
$this->imageProcessor->saveCropped($source, $target, 150, 150);

// Catalogue card: do not crop the product; use white margins
$this->imageProcessor->savePadded($source, $target, 400, 400, 'ffffff');
```

The last option, `saveBlurredThumbnail()`, is useful for grids of uniform tiles when you do not want to crop images. A blurred background fills the frame instead of empty margins. Album thumbnails and download screenshot previews use this method.

::: danger
`saveStretched()` is the only method that does **not** preserve proportions: an image with a different shape will be flattened or stretched. Use it only when the source already has the desired proportions and needs to be brought to an exact size. In all other cases, use `saveCropped()` or `savePadded()`.
:::

**Which part of the image is kept when cropping.** By default, `saveCropped()` uses the center. To keep another part, pass a `Johncms\Image\ImagePosition` enum value:

```php
// The bottom of a portrait is usually unimportant, but do not crop the head
$this->imageProcessor->saveCropped($source, $target, 300, 300, ImagePosition::Top);
```

Values: `TopLeft`, `Top`, `TopRight`, `Left`, `Center`, `Right`, `BottomLeft`, `Bottom`, `BottomRight`.

**Background color.** `savePadded()` accepts any color understood by the driver: `'fff'`, `'#ffcc00'`, `'rgb(255, 0, 0)'`. To keep margins transparent, pass `ImageProcessorInterface::TRANSPARENT` and save to a format with an alpha channel, such as PNG or WebP:

```php
$this->imageProcessor->savePadded($source, $dir . 'cover.png', 400, 400, ImageProcessorInterface::TRANSPARENT);
```

::: warning
JPEG does not support transparent pixels. If you save to JPEG, the margins use the driver's background color instead of being transparent.
:::

#### Watermark

```php
$this->imageProcessor->saveWatermarked($source, $target, UPLOAD_PATH . 'watermark.png');
```

By default, the watermark is placed in the bottom-right corner, opaque and flush with the edge. Set its position with the same `ImagePosition` enum, opacity with a number from 0 to 100, and the distance from the edge in pixels:

```php
$this->imageProcessor->saveWatermarked(
    $source,
    $target,
    $watermark,
    ImagePosition::BottomRight,
    opacity: 60,
    offset: 20
);
```

::: info
The watermark is applied at its original size; it is not fitted to the image. A small logo stretched over a large photo would be blurry, so prepare a file at the required size or keep several watermark sizes for different image dimensions.
:::

## Handling errors

Anything the service cannot handle — a corrupt file, unsupported format, or unwritable directory — results in one exception: `Johncms\Image\ImageProcessingException`.

```php
try {
    $this->imageProcessor->saveScaledDown($source, $target, 400, 300);
} catch (ImageProcessingException $exception) {
    // tell the user that the image could not be uploaded
}
```

::: warning
Do not catch `\Exception` around image processing. Along with a failed upload, such a block would swallow a real error in the code, and the visitor would see “image upload failed” when the module is actually broken.
:::

## Previews

A preview is an image shown in place of the original in a list. Generating it on every request is expensive: a page with twenty attachments would decode, resize, and blur twenty JPEGs each time. Generate the preview once and store it on disk.

`Johncms\Image\ThumbnailGenerator` does this. Inject it through the constructor as you would the image service. It returns the path to the finished file and regenerates it only if the file is missing or the original is newer:

```php
// Exactly 220×300, with a blurred background, always JPEG
$preview = $this->thumbnails->blurredBackdrop($path, 220, 300);

// A smaller copy that keeps the source format
$preview = $this->thumbnails->scaledDown($path, 100, 100);
```

The cache is in `data/cache/thumbnails`, **outside the site directory**, intentionally: a controller serves previews, so it can check whether the visitor may see the image. A directory served directly by the web server cannot do that.

The cache is cleared with the rest of the cache; no extra configuration is needed:

```bash
php system/bin/console cache:clear
```

### Serving previews

Serve the finished file with `Johncms\Http\CachedImageResponse`:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Controllers;

use Johncms\Http\CachedImageResponse;
use Johncms\Http\Request;
use Johncms\Image\ImageProcessingException;
use Johncms\Image\ThumbnailGenerator;
use Symfony\Component\HttpFoundation\Response;

final readonly class CoverPreviewController
{
    public function __construct(
        private CoverRepositoryInterface $covers,
        private ThumbnailGenerator $thumbnails,
        private StorageInterface $storage,
    ) {
    }

    public function cover(Request $request, int $id): Response
    {
        $cover = $this->covers->findById($id);
        if ($cover === null) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        try {
            $preview = $this->storage->withLocalCopy(
                'covers/' . $cover->id . '.jpg',
                fn(string $path): string => $this->thumbnails->scaledDown($path, 220, 300)
            );
        } catch (ImageProcessingException | StorageException) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $response = new CachedImageResponse($preview);
        // A request after the cache expires gets 304 instead of the image
        $response->isNotModified($request);

        return $response;
    }
}
```

`CachedImageResponse` sets `Content-Type`, `Content-Length`, `Last-Modified`, and `Cache-Control: private` with a one-week lifetime. Do not build a `BinaryFileResponse` manually: the core deliberately does not call `Response::prepare()`, so a regular file response would be sent with the `text/html` content type.

::: info
The cache is marked `private`, not `public`. Otherwise, a proxy in front of the site could serve a cached copy to anyone, including people who should not see the image. This does not affect the visitor's own browser, which makes the repeated requests on a page full of thumbnails.
:::

### Never take a path from the request

Address an image **by the ID of the record it belongs to**, and build the path in the controller:

```php
$r->get('/my-module/preview/{id:number}', [CoverPreviewController::class, 'cover'])
    ->name('my_module.preview');
```

A link such as `preview.php?img=/upload/...` invites directory traversal: a name containing `../` can direct a read anywhere on disk.

If the filename must be in the URL, for example to request a specific screenshot in a directory, one measure is not enough. Restrict the route with a regular expression:

```php
$r->get('/my-module/preview/{id:number}/{name}', [CoverPreviewController::class, 'screen'])
    ->name('my_module.screen_preview')
    ->requirements(['name' => '[A-Za-z0-9_.\-]+']);
```

…and **also** remove any path from the name:

```php
public function screen(Request $request, int $id, string $name): Response
{
    $path = 'covers/screens/' . $id . '/' . basename($name);

    if (! $this->storage->exists($path)) {
        return new Response('', Response::HTTP_NOT_FOUND);
    }

    // ...continue as in the example above
}
```

::: info
There are two checks here, and the [disk](storage.md) performs a third: it prevents access outside its root. A path containing `../` throws an exception instead of reading another file. The route's regular expression filters obvious cases, and `basename()` removes the path from the name.

If you read the file directly from the filesystem instead of through the disk, check the boundary yourself: compare `realpath()` for the full path with `realpath()` for the directory and make sure the first starts with the second.
:::

## Drivers and settings

Processing uses the **Imagick** extension if it is installed, otherwise **GD**. The choice is automatic; no configuration is needed.

Decoding rules are set in one place, the `manager()` method of `InterventionImageProcessor`:

| Setting | Value | Purpose |
|---|---|---|
| `autoOrientation` | enabled | A phone photo stores rotation in EXIF, not in its pixels. Without this, it would be saved on its side. |
| `decodeAnimation` | disabled | The CMS stores one frame. Splitting an animated GIF into frames would process every frame and save the first. |
| `strip` | enabled | Photo metadata may contain GPS coordinates. The saved file is public. |

::: warning
Automatic rotation requires the `ext-exif` extension. It is included in the Docker image. If it is missing on your host, the library will simply not rotate the image; no error is raised.
:::

## If the operation you need is missing

First check whether you can combine existing operations. Creating several sizes of one image requires only several calls with the same source.

```php
// Original within reasonable bounds, large copy, and list thumbnail
$this->imageProcessor->saveScaledDown($source, $dir . 'orig.jpg', 1920, 1080);
$this->imageProcessor->saveScaledDown($source, $dir . 'big.jpg', 800, 600);
$this->imageProcessor->saveBlurredThumbnail($source, $dir . 'thumb.jpg', 400, 300);
```

If that is not enough, for example, if you need to rotate by a specific angle or combine several layers, decide who else could use the operation.

### An operation useful to everyone

`ImageProcessorInterface` is part of the core. Do not add a method to it in your module: an update to the CMS will overwrite the change. Propose the change in the [JohnCMS repository](https://github.com/johncms/johncms). The method can then be added for everyone and implemented once.

### An operation needed only by your module

The image service has no extension points like the [sanitizer policies](html-sanitizer.md). If an operation is too specific to add to the core, process the image in your module. The [Intervention Image](https://image.intervention.io/) library is a CMS dependency and is available to your code.

::: warning
This has a cost: your module becomes tied to a major library version, and an update in the next CMS version may break it. Keep this code **in one class in your module**, just as the core keeps it in `InterventionImageProcessor`. Then fixing it requires changing one file.
:::

::: danger
Do not create a wrapper that repeats the library API. A set of `resize()`, `crop()`, and `blur()` methods adds nothing; it copies the wrapped API and spreads knowledge of the library to every caller. Name a method for the **task**, not the operation: `saveBlurredThumbnail()`, not `crop()` plus `blur()` plus `insert()`.
:::

## Uploading images from the editor and file fields

`StoreEditorImageUseCase::execute(UploadedFileDTO $upload, string $directory,
?EditorImageFormat $format = null)` checks the image, its size and dimensions, processes it,
and saves it through `FileStore`. By default, the format comes from the editor settings. An
explicit `EditorImageFormat::Original` preserves the source format during processing. File
fields in collections use it to respect their own list of allowed MIME types.

The record name and extension always match the confirmed content format, including when saving
without re-encoding and when saving GIFs. A file named with a `.php` extension but containing
a real PNG is given a `.png` name; the disk path uses the same safe extension. GIF animation
is preserved.
