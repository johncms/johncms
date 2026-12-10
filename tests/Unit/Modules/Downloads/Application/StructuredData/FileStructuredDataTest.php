<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Downloads\Application\StructuredData;

use Johncms\Modules\Downloads\Application\DTO\FileSchemaContextDTO;
use Johncms\Modules\Downloads\Application\StructuredData\FileSchemaExtensionInterface;
use Johncms\Modules\Downloads\Application\StructuredData\FileStructuredData;
use Johncms\Seo\StructuredData;
use PHPUnit\Framework\TestCase;

/**
 * A file is described neutrally, and a module that knows what it is may say more.
 */
final class FileStructuredDataTest extends TestCase
{
    public function testAFileIsACreativeWorkWithItsFirstScreenshot(): void
    {
        $graph = new StructuredData();

        (new FileStructuredData($graph, []))->describe($this->file(), 'About it', 'Uploader', 1_700_000_000);

        self::assertSame(
            [[
                '@type'         => 'CreativeWork',
                'name'          => 'Release 1.0',
                'url'           => 'https://example.test/downloads/release-7/',
                'datePublished' => date(DATE_ATOM, 1_700_000_000),
                'description'   => 'About it',
                'author'        => ['@type' => 'Person', 'name' => 'Uploader'],
                'image'         => 'https://example.test/upload/1.png',
            ]],
            $graph->all(),
        );
    }

    public function testAnExtensionTurnsItIntoWhatItIs(): void
    {
        $graph = new StructuredData();
        $software = new class implements FileSchemaExtensionInterface {
            public function extend(array $node, FileSchemaContextDTO $file): array
            {
                return $file->categoryId === 3 ? ['@type' => 'SoftwareApplication'] + $node : $node;
            }
        };

        (new FileStructuredData($graph, [$software]))->describe($this->file(), '', '', 1_700_000_000);

        self::assertSame('SoftwareApplication', $graph->all()[0]['@type']);
        self::assertArrayNotHasKey('author', $graph->all()[0], 'An unknown uploader is not named.');
    }

    private function file(): FileSchemaContextDTO
    {
        return new FileSchemaContextDTO(
            id:          7,
            categoryId:  3,
            name:        'Release 1.0',
            url:         'https://example.test/downloads/release-7/',
            downloadUrl: 'https://example.test/downloads/load/7/',
            screenshots: ['https://example.test/upload/1.png', 'https://example.test/upload/2.png'],
            votesPlus:   2,
            votesMinus:  0,
        );
    }
}
