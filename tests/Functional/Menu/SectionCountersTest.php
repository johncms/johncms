<?php

declare(strict_types=1);

namespace Tests\Functional\Menu;

use Dom\HTMLDocument;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The sections of the site as the main menu and the tiles of the home page show them: where each
 * leads, who sees it, and the badge with what is new in it. Every section is declared by its own
 * module, and the menu and the tiles draw the same lines.
 *
 * A section is told by the address it leads to, not by its words: the site answers in its own
 * language.
 */
final class SectionCountersTest extends FunctionalTestCase
{
    private const array SECTIONS = [
        '/news/', '/forum/', '/guestbook/ga', '/downloads/', '/library/', '/community/', '/help/', '/contacts/',
    ];

    public function testAGuestIsShownTheSectionsOfTheSite(): void
    {
        $menu = $this->menu($this->page('/'));

        foreach (self::SECTIONS as $section) {
            self::assertArrayHasKey($section, $menu, $section . ' is missing from the main menu.');
        }

        self::assertArrayNotHasKey('/admin/', $menu);
        self::assertArrayNotHasKey('/guestbook/ga?do=set', $menu);
    }

    public function testTheAlbumsAreShownOnlyToAMemberAsTheyAreClosedToAGuest(): void
    {
        self::assertArrayNotHasKey('/album/', $this->menu($this->page('/')));
        self::assertArrayHasKey('/album/', $this->menu($this->page('/', FunctionalUserFactory::create())));
    }

    public function testTheStaffAreShownThePanelAndTheChatOfTheAdministration(): void
    {
        $menu = $this->menu($this->page('/', FunctionalUserFactory::createSupervisor()));

        self::assertArrayHasKey('/admin/', $menu);
        self::assertArrayHasKey('/guestbook/ga?do=set', $menu);
    }

    public function testNothingNewMeansNoBadge(): void
    {
        $menu = $this->menu($this->page('/'));

        foreach (self::SECTIONS as $section) {
            if ($section !== '/community/') {
                self::assertNull($menu[$section], $section . ' has a badge with nothing new in it.');
            }
        }
    }

    public function testTheTopicsAMemberHasNotReadAreCountedOnTheForum(): void
    {
        Fixture::insert('forum_topic', ['name' => 'Unread', 'last_post_date' => time()]);

        self::assertSame('+1', $this->menu($this->page('/', FunctionalUserFactory::create()))['/forum/']);
        self::assertNull($this->menu($this->page('/'))['/forum/'], 'A guest has read nothing and nothing is new for them.');
    }

    public function testTheEntriesOfTheLastDayAreCountedOnTheGuestbookAndOnTheChatOfTheAdministration(): void
    {
        Fixture::insert('guest', ['adm' => 0, 'time' => time(), 'text' => 'Hello']);
        Fixture::insert('guest', ['adm' => 1, 'time' => time(), 'text' => 'Staff only']);
        Fixture::insert('guest', ['adm' => 1, 'time' => time(), 'text' => 'Staff only too']);

        $menu = $this->menu($this->page('/', FunctionalUserFactory::createSupervisor()));

        self::assertSame('+1', $menu['/guestbook/ga']);
        self::assertSame('+2', $menu['/guestbook/ga?do=set']);
    }

    public function testTheNewFilesArticlesAndPhotosAreCounted(): void
    {
        Fixture::insert('download__files', ['name' => 'New', 'type' => 2, 'time' => time()]);
        Fixture::insert('library_texts', ['name' => 'New', 'premod' => 1, 'time' => time()]);
        $user = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $user->id, 'access' => 4]);
        Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $user->id, 'access' => 4, 'time' => time()]);
        Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $user->id, 'access' => 4, 'time' => time() - 4 * 86400]);
        $protected = Fixture::insert('cms_album_cat', ['user_id' => $user->id, 'access' => 2]);
        Fixture::insert('cms_album_files', ['album_id' => $protected, 'user_id' => $user->id, 'access' => 4, 'time' => time()]);

        $menu = $this->menu($this->page('/', $user));

        self::assertSame('+1', $menu['/downloads/']);
        self::assertSame('+1', $menu['/library/']);
        self::assertSame('+1', $menu['/album/']);
        self::assertSame('+1', $this->menu($this->page('/', FunctionalUserFactory::createSupervisor()))['/album/']);
    }

    public function testTheMembersWhoJoinedToday(): void
    {
        FunctionalUserFactory::create();
        FunctionalUserFactory::create();

        self::assertSame('+2', $this->menu($this->page('/'))['/community/']);
    }

    /**
     * The news count as new for as many days as the home page keeps them; a site that keeps them
     * there for no particular time counts none.
     */
    public function testTheNewsOfTheDaysTheHomePageKeepsThemAreCounted(): void
    {
        $this->container()->get(\Johncms\Modules\Collections\Application\Services\CollectionDeclarationsSynchronizer::class)->synchronize();
        $collection = $this->container()->get(\Johncms\Modules\News\Application\Collections\NewsReadServiceInterface::class)->collection()->id;
        Fixture::insert('collection_items', ['collection_id' => $collection, 'name' => 'Fresh', 'code' => 'fresh', 'active' => 1, 'created_at' => date('Y-m-d H:i:s')]);

        self::assertNull($this->menu($this->page('/'))['/news/']);

        $page = $this->withConfig(['news' => ['homepage_days' => 3]], fn (): HTMLDocument => $this->page('/'));

        self::assertSame('+1', $this->menu($page)['/news/']);
        self::assertSame('+1', $this->tiles($page)['/news/']);
    }

    /**
     * The tiles are the sections of the main menu, in its order, with the same counters.
     */
    public function testTheTilesOfTheHomePageAreTheSectionsOfTheMainMenu(): void
    {
        Fixture::insert('download__files', ['name' => 'New', 'type' => 2, 'time' => time()]);

        $tiles = $this->tiles($this->page('/'));

        self::assertSame(self::SECTIONS, array_keys($tiles));
        self::assertSame('+1', $tiles['/downloads/']);
        self::assertNull($tiles['/forum/']);
    }

    private function page(string $uri, ?User $user = null): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $user === null ? [] : $this->actingAs($user));

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return array<string, ?string> The badge of every line of the main menu, by where it leads.
     */
    private function menu(HTMLDocument $page): array
    {
        $lines = [];

        foreach ($page->querySelectorAll('[data-site-menu] > li > a') as $link) {
            $element = $link->querySelector('.badge');
            if ($element !== null) {
                self::assertSame('ltr', $element->getAttribute('dir'));
            }
            $badge = $element?->textContent;
            $lines[(string) $link->getAttribute('href')] = $badge === null ? null : trim($badge);
        }

        return $lines;
    }

    /**
     * @return array<string, ?string> The badge of every tile of the home page, by where it leads.
     */
    private function tiles(HTMLDocument $page): array
    {
        $tiles = [];

        foreach ($page->querySelectorAll('.site-home__tile') as $tile) {
            $badge = $tile->querySelector('.badge')?->textContent;
            $tiles[(string) $tile->getAttribute('href')] = $badge === null ? null : trim($badge);
        }

        return $tiles;
    }
}
