<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\Element;
use Dom\HTMLDocument;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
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

    public function testTheTagsWrittenForAFileLeaveItsHeadingAndStructuredDataAlone(): void
    {
        $file = $this->file('<p>Requirements and installation.</p>');
        DownloadFile::query()->whereKey($file)->update(['meta_title' => 'Download the release', 'meta_description' => 'The newest "release" & its notes']);

        $page = $this->page('/downloads/system/release-' . $file . '/');

        self::assertStringStartsWith('Download the release | ', $this->text($page, 'title'));
        self::assertSame('Release', $this->text($page, 'h1'));
        self::assertSame('The newest "release" & its notes', $page->querySelector('meta[name="description"]')?->getAttribute('content'));
        self::assertSame('Download the release', $page->querySelector('meta[property="og:title"]')?->getAttribute('content'));
        $graph = json_decode($this->text($page, 'script[type="application/ld+json"]'), true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $work = array_values(array_filter($graph, static fn (array $node): bool => $node['@type'] === 'CreativeWork'))[0];
        self::assertSame('Release', $work['name']);
        self::assertSame('Requirements and installation.', $work['description']);
    }

    public function testAFileWithoutTagsOfItsOwnIsTitledWithItsName(): void
    {
        $file = $this->file('');

        self::assertStringStartsWith('Release — ', $this->text($this->page('/downloads/system/release-' . $file . '/'), 'title'));
    }

    public function testTheTagsWrittenForACategoryLeaveItsHeadingAlone(): void
    {
        $file = $this->file('', 'Releases of the system');
        DownloadCategory::query()->update(['meta_title' => 'All the releases', 'meta_description' => 'Every version']);
        for ($i = 0; $i < 60; $i++) {
            $row = DownloadFile::query()->findOrFail($file)->replicate();
            $row->slug = 'release-copy-' . $i;
            $row->save();
        }

        $page = $this->page('/downloads/system/');
        self::assertStringStartsWith('All the releases | ', $this->text($page, 'title'));
        self::assertSame('System', $this->text($page, 'h1'));
        self::assertSame('Every version', $page->querySelector('meta[name="description"]')?->getAttribute('content'));

        $second = $this->page('/downloads/system/?page=2');
        self::assertMatchesRegularExpression('/^All the releases — \S+ 2 \| /u', $this->text($second, 'title'));
        self::assertMatchesRegularExpression('/^Every version — \S+ 2$/u', (string) $second->querySelector('meta[name="description"]')?->getAttribute('content'));
    }

    public function testTheMainPageTakesItsTagsFromTheSettings(): void
    {
        $page = $this->withConfig(
            ['johncms' => ['downloads_meta_title' => 'Free programs', 'downloads_meta_description' => 'Programs and music']],
            fn (): HTMLDocument => $this->page('/downloads/')
        );

        self::assertStringStartsWith('Free programs | ', $this->text($page, 'title'));
        self::assertSame('Загрузки', $this->text($page, 'h1'));
        self::assertSame('Programs and music', $page->querySelector('meta[name="description"]')?->getAttribute('content'));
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
        return $this->page($uri)->querySelector('meta[name="description"]');
    }

    private function page(string $uri): HTMLDocument
    {
        $response = $this->handleRequest($uri);
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    private function text(HTMLDocument $page, string $selector): string
    {
        return trim((string) $page->querySelector($selector)?->textContent);
    }
}
