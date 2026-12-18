<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Modules\Downloads\Application\Services\PanelUploadLimit;
use Johncms\Modules\Downloads\Application\UseCases\AttachScreenshotUseCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The screenshots a form of the panel brings, as the request has them: each one is attached or
 * refused on its own.
 */
final readonly class PanelScreenshotUploads
{
    public function __construct(
        private AttachScreenshotUseCase $attachScreenshot,
        private PanelUploadLimit $uploadLimit,
    ) {
    }

    /**
     * @return array{int, list<string>} How many were attached, and why the others were not.
     */
    public function attach(int $fileId, mixed $pictures): array
    {
        $attached = 0;
        $refused = [];
        foreach (is_array($pictures) ? $pictures : [] as $picture) {
            if (! $picture instanceof UploadedFile) {
                continue;
            }
            $error = $picture->isValid()
                ? $this->attachScreenshot->execute($fileId, $picture->getPathname())
                : $this->uploadLimit->refusal($picture->getError());
            if ($error === null) {
                $attached++;
            } else {
                $refused[] = $picture->getClientOriginalName() . ': ' . $error;
            }
        }

        return [$attached, $refused];
    }
}
