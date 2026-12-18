<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Finding one's way in the downloads of the panel: they open on the files, every screen of the
 * module is a tab of it, and a section leads to its files and back.
 */
final class DownloadsAdminNavigationTest extends FunctionalTestCase
{
    private const array TABS = [
        '/admin/downloads',
        '/admin/downloads/sections',
        '/admin/downloads/moderation',
        '/admin/downloads/maintenance',
    ];

    public function testTheDownloadsOpenOnTheFilesWithATabForEveryScreen(): void
    {
        $page = $this->page('/admin/downloads', $this->moderator());

        self::assertNotNull($page->querySelector('[data-live-list-region="results"]'), 'The list of the files.');
        self::assertSame(self::TABS, $this->tabs($page));
        self::assertSame('/admin/downloads', $page->querySelector('.nav-tabs .nav-link.active')?->getAttribute('href'));
    }

    public function testEachScreenMarksItsOwnTab(): void
    {
        $moderator = $this->moderator();

        foreach (array_slice(self::TABS, 1) as $url) {
            $page = $this->page($url, $moderator);

            self::assertSame(self::TABS, $this->tabs($page), $url);
            self::assertSame($url, $page->querySelector('.nav-tabs .nav-link.active')?->getAttribute('href'), $url);
        }
    }

    public function testTheSettingsAreATabOnlyForTheSiteOwner(): void
    {
        $owner = FunctionalUserFactory::createWithPermissions([
            CorePermissions::ADMIN_ACCESS,
            CorePermissions::ADMIN_SETTINGS_MANAGE,
            DownloadsPermissions::MODERATE,
        ]);

        self::assertSame([...self::TABS, '/admin/downloads/settings'], $this->tabs($this->page('/admin/downloads', $owner)));
    }

    public function testTheFilesWaitingForAModeratorAreCountedOnTheTabAndInTheMenu(): void
    {
        Fixture::insert('download__files', ['type' => 3, 'name' => 'a.zip', 'dir' => 'files/downloads/a', 'rus_name' => 'Pending']);
        Fixture::insert('download__files', ['type' => 2, 'name' => 'b.zip', 'dir' => 'files/downloads/a', 'rus_name' => 'Published']);

        $page = $this->page('/admin/downloads/sections', $this->moderator());

        self::assertSame('1', trim((string) $page->querySelector('.nav-tabs a[href="/admin/downloads/moderation"] .badge')?->textContent));
        self::assertSame('1', trim((string) $page->querySelector('.admin-nav__item[href="/admin/downloads"] .admin-nav__count')?->textContent));
    }

    public function testASectionLeadsToItsFilesAndTheFilesBackToIt(): void
    {
        $music = Fixture::insert('download__category', ['refid' => 0, 'name' => 'music', 'dir' => 'files/downloads/music', 'rus_name' => 'Music']);
        $rock = Fixture::insert('download__category', ['refid' => $music, 'name' => 'rock', 'dir' => 'files/downloads/music/rock', 'rus_name' => 'Rock']);
        $moderator = $this->moderator();

        $tree = $this->page('/admin/downloads/sections', $moderator);
        $names = [];
        foreach ($tree->querySelectorAll('.admin-downloads-tree__name') as $link) {
            $names[trim($link->textContent)] = $link->getAttribute('href');
        }
        self::assertSame(['Music' => '/admin/downloads?section=' . $music, 'Rock' => '/admin/downloads?section=' . $rock], $names);

        $files = $this->page('/admin/downloads?section=' . $rock, $moderator);
        $section = $files->querySelector('.admin-downloads-section');
        self::assertNotNull($section);
        self::assertSame('Music / Rock', trim((string) $section->querySelector('.admin-downloads-section__title')?->textContent), 'The whole path of the section.');
        self::assertNotNull($section->querySelector('a[href="/admin/downloads/categories/' . $rock . '/edit"]'));
        self::assertNotNull($section->querySelector('a[href="/admin/downloads/maintenance/' . $rock . '/import"]'));

        self::assertNull($this->page('/admin/downloads', $moderator)->querySelector('.admin-downloads-section'), 'Not narrowed to a section.');
    }

    private function moderator(): User
    {
        return FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, DownloadsPermissions::MODERATE]);
    }

    private function page(string $uri, User $user): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $this->actingAs($user));
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    /** @return list<string> */
    private function tabs(HTMLDocument $page): array
    {
        $urls = [];
        foreach ($page->querySelectorAll('.admin-page__head .nav-tabs .nav-link') as $link) {
            $urls[] = (string) $link->getAttribute('href');
        }

        return $urls;
    }
}
