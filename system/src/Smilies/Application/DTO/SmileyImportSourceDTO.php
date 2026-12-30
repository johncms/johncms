<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\DTO;

/** A folder of pictures that becomes a set of smilies. */
final readonly class SmileyImportSourceDTO
{
    /**
     * @param string                      $key     Says that the source has been imported.
     * @param array<string, string>       $names   By the code of the language.
     * @param array<string, string>       $files   The code of each picture, by the path of the file.
     * @param bool                        $active  Whether the set is offered.
     * @param bool                        $shipped Whether the CMS ships it now: its codes give way to those the site has.
     * @param array<string, list<string>> $aliases The other codes, by the path of the file.
     * @param array<string, string>       $stills  The picture without the motion, by the path of the file.
     */
    public function __construct(
        public string $key,
        public array $names,
        public bool $staff,
        public array $files,
        public bool $active = true,
        public bool $shipped = false,
        public array $aliases = [],
        public array $stills = [],
    ) {
    }
}
