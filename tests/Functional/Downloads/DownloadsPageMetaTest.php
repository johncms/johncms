<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\Element;
use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * A file and a category are described by what is written about them, and a page with nothing
 * written about it gets no description rather than its title once more.
 */
final class DownloadsPageMetaTest extends FunctionalTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0777, true);
        file_put_contents($this->directory . '/release.zip', 'a download');
    }

    protected function tearDown(): void
    {
        unlink($this->directory . '/release.zip');
        rmdir($this->directory);

        parent::tearDown();
    }

    public function testAFileIsDescribedByWhatIsWrittenAboutIt(): void
    {
        $file = $this->file('<p>Requirements and installation.</p><pre><code>composer install</code></pre><p>Back up the site first.</p>');

        self::assertSame('Requirements and installation. Back up the site first.', $this->description('/downloads/system/release-' . $file . '/'));
    }

    public function testAFileIsANeutralCreativeWork(): void
    {
        $file = $this->file('<p>Requirements and installation.</p>');

        $response = $this->handleRequest('/downloads/system/release-' . $file . '/');
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        $graph = json_decode((string) $page->querySelector('script[type="application/ld+json"]')?->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $work = array_values(array_filter($graph, static fn (array $node): bool => $node['@type'] === 'CreativeWork'))[0] ?? null;

        self::assertNotNull($work);
        self::assertSame('Release', $work['name']);
        self::assertSame('Requirements and installation.', $work['description']);
        self::assertStringEndsWith('/downloads/system/release-' . $file . '/', $work['url']);
    }

    public function testAFileWithoutADescriptionGetsNone(): void
    {
        $file = $this->file('');

        self::assertNull($this->meta('/downloads/system/release-' . $file . '/'));
    }

    public function testACategoryIsDescribedByItsDescription(): void
    {
        $this->file('', 'Releases of the system');

        self::assertSame('Releases of the system', $this->description('/downloads/system/'));
        self::assertNull($this->meta('/downloads/'), 'The index has nothing written about it.');
    }

    private function file(string $about, string $categoryDescription = ''): int
    {
        $category = Fixture::insert('download__category', [
            'name'     => 'system',
            'slug'     => 'system',
            'dir'      => $this->directory,
            'rus_name' => 'System',
            'desc'     => $categoryDescription,
            'total'    => 1,
            'sort'     => 1,
        ]);
        return Fixture::insert('download__files', [
            'refid'    => $category,
            'type'     => 2,
            'name'     => 'release.zip',
            'slug'     => 'release',
            'dir'      => $this->directory,
            'rus_name' => 'Release',
            'about'    => $about,
            'time'     => time(),
        ]);
    }

    private function description(string $uri): string
    {
        return (string) $this->meta($uri)?->getAttribute('content');
    }

    private function meta(string $uri): ?Element
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR)->querySelector('meta[name="description"]');
    }
}
