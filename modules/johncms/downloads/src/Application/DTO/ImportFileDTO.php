<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

/**
 * What the form of an import by a link sends: where the file is, what it is called on disk and on
 * the site, and the screenshot uploaded with it.
 */
final readonly class ImportFileDTO
{
    public function __construct(
        public string $url,
        public string $filename = '',
        public string $title = '',
        public string $linkText = '',
        public string $description = '',
        public ?string $screenshotPath = null,
    ) {
    }
}
