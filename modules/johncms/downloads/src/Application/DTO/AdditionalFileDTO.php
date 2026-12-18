<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

/** An additional file uploaded from the page of a file in the panel. */
final readonly class AdditionalFileDTO
{
    /**
     * @param string|null $uploadPath Where the uploaded file waits; null when nothing was uploaded.
     * @param string      $uploadName Its name on the computer it came from.
     * @param string      $title      The text of its link; the name of the file when left empty.
     */
    public function __construct(
        public string $title,
        public ?string $uploadPath = null,
        public string $uploadName = '',
        public int $uploadSize = 0,
    ) {
    }
}
