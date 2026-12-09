<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The collections of the downloads and the search: each marks itself among the chips, and the
 * search tells a query not sent yet from one that found nothing or was not taken.
 */
final class DownloadsCollectionsTest extends FunctionalTestCase
{
    public function testTheSearchTellsItsStatesApart(): void
    {
        Fixture::insert('download__files', ['type' => 2, 'name' => 'squirrel.jpg', 'dir' => '/nowhere', 'rus_name' => 'Squirrel', 'time' => time()]);

        $initial = $this->page('/downloads/search/');
        self::assertSame('page', $initial->querySelector('.site-chip[href="/downloads/search/"]')?->getAttribute('aria-current'));
        self::assertSame('noindex,follow', $initial->querySelector('meta[name="robots"]')?->getAttribute('content'));
        self::assertStringEndsWith('/downloads/search/', (string) $initial->querySelector('link[rel="canonical"]')?->getAttribute('href'));
        self::assertNull($initial->querySelector('#downloads-list-title'), 'Nothing is listed before a search.');
        self::assertNotNull($initial->querySelector('.site-empty-state'));

        $short = $this->page('/downloads/search/?search=s');
        self::assertSame('true', $short->querySelector('input[name="search"]')?->getAttribute('aria-invalid'), 'A query too short is refused beside the field.');
        self::assertSame('s', $short->querySelector('input[name="search"]')->getAttribute('value'));

        $found = $this->page('/downloads/search/?search=squir');
        self::assertCount(1, $found->querySelectorAll('.site-dl-file'));

        $nothing = $this->page('/downloads/search/?search=elephant&id=1');
        self::assertCount(0, $nothing->querySelectorAll('.site-dl-file'));
        self::assertNotNull($nothing->querySelector('#downloads-list-title'));
        self::assertNotNull($nothing->querySelector('.site-empty-state'));
        self::assertTrue($nothing->querySelector('#downloads-search-description')?->hasAttribute('checked'), 'The option stays chosen.');
    }

    public function testSearchCanonicalKeepsTheSearchModeAndPageAndRemainsNoindex(): void
    {
        for ($index = 1; $index <= 11; $index++) {
            Fixture::insert('download__files', [
                'type'     => 2,
                'name'     => sprintf('squirrel-%02d.jpg', $index),
                'dir'      => '/nowhere',
                'rus_name' => sprintf('Image %02d', $index),
                'about'    => sprintf('Squirrel description %02d', $index),
            ]);
        }

        $firstPage = $this->page('/downloads/search/?search=squir&id=1&utm_source=campaign');
        self::assertSame('noindex,follow', $firstPage->querySelector('meta[name="robots"]')?->getAttribute('content'));
        self::assertStringEndsWith('/downloads/search/?search=squir&id=1', (string) $firstPage->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        $secondPage = $this->page('/downloads/search/?search=squir&id=1&page=2&utm_source=campaign');
        self::assertSame('noindex,follow', $secondPage->querySelector('meta[name="robots"]')?->getAttribute('content'));
        self::assertStringEndsWith('/downloads/search/?search=squir&id=1&page=2', (string) $secondPage->querySelector('link[rel="canonical"]')?->getAttribute('href'));
    }

    public function testTheNewFilesOfACategorySayWhichOne(): void
    {
        // The list of a category is read from its folder, which has to exist.
        $directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $category = Fixture::insert('download__category', ['name' => 'docs', 'slug' => 'docs', 'dir' => $directory, 'rus_name' => 'Documents']);

        try {
            $page = $this->page('/downloads/new/?id=' . $category);
        } finally {
            rmdir($directory);
        }

        self::assertSame('page', $page->querySelector('.site-chip[href="/downloads/new/"]')?->getAttribute('aria-current'));
        self::assertSame('/downloads/docs/', $page->querySelector('.site-page-heading__subtitle a')?->getAttribute('href'));
    }

    public function testTopUserAndCommentReviewPagesHaveCanonicalAddresses(): void
    {
        $popular = $this->page('/downloads/top/?utm_source=campaign');
        self::assertStringEndsWith('/downloads/top/', (string) $popular->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        $popularAlias = $this->page('/downloads/top/popular/?utm_source=campaign');
        self::assertStringEndsWith('/downloads/top/', (string) $popularAlias->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        $downloaded = $this->page('/downloads/top/downloaded/?utm_source=campaign');
        self::assertStringEndsWith('/downloads/top/downloaded/', (string) $downloaded->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        $topUsers = $this->page('/downloads/top-users/?utm_source=campaign');
        self::assertStringEndsWith('/downloads/top-users/', (string) $topUsers->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        $user = FunctionalUserFactory::create();
        $userFiles = $this->page('/downloads/user-files/' . $user->id . '/?utm_source=campaign');
        self::assertStringEndsWith('/downloads/user-files/' . $user->id . '/', (string) $userFiles->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        $review = $this->withConfig(
            ['johncms' => ['mod_down_comm' => true]],
            fn (): HTMLDocument => $this->page('/downloads/comments-review/?utm_source=campaign')
        );
        self::assertStringEndsWith('/downloads/comments-review/', (string) $review->querySelector('link[rel="canonical"]')?->getAttribute('href'));
    }

    public function testPagedPublicUserListsKeepTheirPageInTheCanonical(): void
    {
        $user = FunctionalUserFactory::create();
        for ($index = 1; $index <= 11; $index++) {
            Fixture::insert('download__files', [
                'type'     => 2,
                'name'     => sprintf('user-file-%02d.zip', $index),
                'dir'      => '/nowhere',
                'rus_name' => sprintf('User file %02d', $index),
                'user_id'  => $user->id,
            ]);
        }

        $page = $this->page('/downloads/user-files/' . $user->id . '/?page=2&utm_source=campaign');
        self::assertStringEndsWith('/downloads/user-files/' . $user->id . '/?page=2', (string) $page->querySelector('link[rel="canonical"]')?->getAttribute('href'));

        for ($index = 1; $index <= 10; $index++) {
            $uploader = FunctionalUserFactory::create();
            Fixture::insert('download__files', [
                'type'     => 2,
                'name'     => sprintf('top-user-file-%02d.zip', $index),
                'dir'      => '/nowhere',
                'rus_name' => sprintf('Top user file %02d', $index),
                'user_id'  => $uploader->id,
            ]);
        }
        $eleventhUploader = FunctionalUserFactory::create();
        Fixture::insert('download__files', [
            'type'     => 2,
            'name'     => 'top-user-file-11.zip',
            'dir'      => '/nowhere',
            'rus_name' => 'Top user file 11',
            'user_id'  => $eleventhUploader->id,
        ]);

        $topUsers = $this->page('/downloads/top-users/?page=2&utm_source=campaign');
        self::assertStringEndsWith('/downloads/top-users/?page=2', (string) $topUsers->querySelector('link[rel="canonical"]')?->getAttribute('href'));
    }

    private function page(string $uri): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->handleRequest($uri)->getContent(), LIBXML_NOERROR);
    }
}
