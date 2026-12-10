<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\DTO;

/**
 * What an extension of the markup of a file may build on: the facts of the file as its page
 * shows them to a guest.
 */
final readonly class FileSchemaContextDTO
{
    /**
     * @param string       $url         Absolute address of the page of the file, without a page of its discussion.
     * @param string       $downloadUrl Absolute address that downloads the main file.
     * @param list<string> $screenshots Absolute addresses of its screenshots, in the order of the page.
     */
    public function __construct(
        public int $id,
        public ?int $categoryId,
        public string $name,
        public string $url,
        public string $downloadUrl,
        public array $screenshots,
        public int $votesPlus,
        public int $votesMinus,
    ) {
    }
}
