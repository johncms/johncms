<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\StructuredData;

use Johncms\Modules\Downloads\Application\DTO\FileSchemaContextDTO;
use Johncms\Seo\StructuredData;

/**
 * A file of the downloads as a CreativeWork of schema.org: its name, what is written about it, its
 * author, the date it was added and its first screenshot. Neutral on purpose: what the file is
 * (a program, a song, a book) is for an extension to say, see FileSchemaExtensionInterface.
 */
final readonly class FileStructuredData
{
    /** @param iterable<FileSchemaExtensionInterface> $extensions */
    public function __construct(
        private StructuredData $structuredData,
        private iterable $extensions,
    ) {
    }

    /**
     * @param string $description What is written about it, as plain text.
     * @param string $author      The name of who uploaded it; empty when unknown.
     * @param int    $addedAt     When it was added, a Unix time.
     */
    public function describe(FileSchemaContextDTO $file, string $description, string $author, int $addedAt): void
    {
        $node = [
            '@type'         => 'CreativeWork',
            'name'          => $file->name,
            'url'           => $file->url,
            'datePublished' => date(DATE_ATOM, $addedAt),
        ];

        if ($description !== '') {
            $node['description'] = $description;
        }

        if ($author !== '') {
            $node['author'] = ['@type' => 'Person', 'name' => $author];
        }

        if ($file->screenshots !== []) {
            $node['image'] = $file->screenshots[0];
        }

        foreach ($this->extensions as $extension) {
            $node = $extension->extend($node, $file);
        }

        $this->structuredData->add($node);
    }
}
