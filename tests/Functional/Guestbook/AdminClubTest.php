<?php

declare(strict_types=1);

namespace Tests\Functional\Guestbook;

use Dom\HTMLDocument;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The chat of the administration is the second guestbook: the same address, the same form, the
 * same clean. Which of the two a visitor reads is a switch kept in the session.
 *
 * What is pinned here survives a change of the switch: each guestbook shows and keeps its own
 * entries, a clean of one leaves the other untouched, and the entries of the club are managed
 * by the staff only.
 */
final class AdminClubTest extends FunctionalTestCase
{
    public function testEachGuestbookShowsItsOwnEntriesOnly(): void
    {
        Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'A public word', 'time' => time()]);
        Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'A secret word', 'time' => time()]);
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());

        $feed = $this->feedText('/guestbook/', $cookies);
        self::assertStringContainsString('A public word', $feed);
        self::assertStringNotContainsString('A secret word', $feed);

        $this->handleRequest('/guestbook/ga?do=set', cookies: $cookies);

        $club = $this->feedText('/guestbook/', $cookies);
        self::assertStringContainsString('A secret word', $club);
        self::assertStringNotContainsString('A public word', $club);
    }

    public function testAVisitorWithoutThePermissionNeverSeesTheClub(): void
    {
        Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'A secret word', 'time' => time()]);
        self::assertStringNotContainsString('A secret word', $this->feedText('/guestbook/', []));
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        // The switch is ignored without the permission, so the feed stays the public one.
        $this->handleRequest('/guestbook/ga?do=set', cookies: $cookies);

        self::assertStringNotContainsString('A secret word', $this->feedText('/guestbook/', $cookies));
    }

    public function testAnEntryIsWrittenIntoTheGuestbookBeingRead(): void
    {
        $staff = FunctionalUserFactory::createSupervisor();
        $cookies = $this->actingAs($staff);

        $this->postForm('/guestbook/', ['message' => '<p>For everybody</p>'], FunctionalUserFactory::createSupervisor());
        $public = GuestbookEntry::query()->sole();
        self::assertFalse($public->adm);
        self::assertSame('<p>For everybody</p>', $public->text);

        $this->handleRequest('/guestbook/ga?do=set', cookies: $cookies);
        $response = $this->postForm('/guestbook/', ['message' => '<p>For the staff</p>'], $staff);
        self::assertSame(302, $response->getStatusCode(), (string) $response->getContent());

        self::assertSame(2, GuestbookEntry::query()->count());
        $club = GuestbookEntry::query()->orderByDesc('id')->first();
        self::assertTrue($club->adm);
        self::assertSame('<p>For the staff</p>', $club->text);
    }

    public function testACleanOfOneGuestbookLeavesTheOtherUntouched(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'Public', 'time' => time()]);
        Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Secret', 'time' => time()]);
        $cookies = $this->actingAs($moderator);

        $this->postForm('/guestbook/clean', ['cl' => '2', 'confirmed' => '1'], $moderator);
        self::assertTrue(GuestbookEntry::query()->sole()->adm, 'Only the club entry survives a clean of the public guestbook.');

        Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'Public again', 'time' => time()]);
        $this->handleRequest('/guestbook/ga?do=set', cookies: $cookies);
        $this->postForm('/guestbook/clean', ['cl' => '2', 'confirmed' => '1'], $moderator);

        self::assertFalse(GuestbookEntry::query()->sole()->adm, 'Only the public entry survives a clean of the club.');
    }

    public function testTheStaffEditsAnEntryOfTheClub(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Draft', 'time' => time()]);
        $cookies = $this->actingAs($moderator);

        $this->handleRequest('/guestbook/ga?do=set', cookies: $cookies);
        $this->postForm('/guestbook/edit?id=' . $id, ['message' => 'Polished'], $moderator);

        self::assertSame('Polished', (string) GuestbookEntry::query()->findOrFail($id)->getRawOriginal('text'));
    }

    public function testTheStaffDeletesAnEntryOfTheClub(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Secret', 'time' => time()]);
        $cookies = $this->actingAs($moderator);

        $this->handleRequest('/guestbook/ga?do=set', cookies: $cookies);
        $response = $this->postForm('/guestbook/delpost', ['id' => (string) $id, 'confirmed' => '1'], $moderator);

        self::assertSame(302, $response->getStatusCode());
        self::assertNull(GuestbookEntry::query()->find($id));
    }

    private function feedText(string $url, array $cookies): string
    {
        $response = $this->handleRequest($url, cookies: $cookies);
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

        return (string) $page->querySelector('#guestbook')?->textContent;
    }
}
