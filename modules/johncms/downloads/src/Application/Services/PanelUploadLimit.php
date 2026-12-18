<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Johncms\Http\UploadLimits;
use Johncms\Modules\Downloads\Application\FilePresenter;

/**
 * The size of a file the panel takes: only what PHP lets through, since the limit of the site is
 * for the uploads of the members. The page tells it before an upload and the forms say it when
 * PHP has refused one.
 */
final readonly class PanelUploadLimit
{
    public function __construct(private UploadLimits $limits)
    {
    }

    /** The largest file in bytes; zero when PHP sets no limit. */
    public function bytes(): int
    {
        return $this->limits->maxUploadBytes();
    }

    /** The same, written for a person; empty when there is no limit. */
    public function label(): string
    {
        $bytes = $this->bytes();

        return $bytes > 0 ? FilePresenter::formatFileSize($bytes) : '';
    }

    /**
     * Why PHP did not hand over an upload, by the code of the error it gave.
     *
     * @param int $error One of the UPLOAD_ERR_* constants.
     */
    public function refusal(int $error): string
    {
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return sprintf(__('The file is larger than the server accepts (%s).'), $this->label());
        }

        return __('The file did not arrive whole. Try again.');
    }
}
