<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\DTO;

/**
 * A set of pictures on the disk of the server to be put into the catalogue once.
 */
final readonly class AvatarImportSourceDTO
{
    /**
     * @param string                $key   What the import is remembered by.
     * @param array<string, string> $names By the code of the language.
     * @param list<string>          $files Absolute paths of the pictures.
     */
    public function __construct(
        public string $key,
        public array $names,
        public array $files,
    ) {
    }
}
