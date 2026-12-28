<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\DTO;

/** A folder of pictures that becomes a set of smilies. */
final readonly class SmileyImportSourceDTO
{
    /**
     * @param string                $key   Says that the source has been imported.
     * @param array<string, string> $names By the code of the language.
     * @param array<string, string> $files The code each picture had, by the path of the file.
     */
    public function __construct(
        public string $key,
        public array $names,
        public bool $staff,
        public array $files,
    ) {
    }
}
