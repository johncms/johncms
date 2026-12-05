<?php

declare(strict_types=1);

namespace Tests\Functional\Guestbook;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\RolePermission;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;
use Johncms\Users\UserPlaceFormatterInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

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

        $club = $this->feedText('/admin-club/', $cookies);
        self::assertStringContainsString('A secret word', $club);
        self::assertStringNotContainsString('A public word', $club);
    }

    public function testAVisitorWithoutThePermissionNeverSeesTheClub(): void
    {
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'A secret word', 'time' => time()]);
        self::assertStringNotContainsString('A secret word', $this->feedText('/guestbook/', []));
        $cookies = $this->actingAs(FunctionalUserFactory::create());

        foreach (['/admin-club/', '/admin-club/edit/' . $id] as $path) {
            self::assertSame(404, $this->handleRequest($path)->getStatusCode());
            self::assertSame(404, $this->handleRequest($path, cookies: $cookies)->getStatusCode());
        }
        self::assertNull($this->page('/guestbook/')->querySelector('[data-site-menu] a[href="/admin-club/"]'));
        self::assertNull($this->page('/guestbook/', $cookies)->querySelector('[data-site-menu] a[href="/admin-club/"]'));
        self::assertStringNotContainsString('A secret word', $this->feedText('/guestbook/', $cookies));
    }

    public function testAnEntryIsWrittenIntoTheGuestbookBeingRead(): void
    {
        $staff = FunctionalUserFactory::createSupervisor();

        $this->postForm('/guestbook/', ['message' => '<p>For everybody</p>'], FunctionalUserFactory::createSupervisor());
        $public = GuestbookEntry::query()->sole();
        self::assertFalse($public->adm);
        self::assertSame('<p>For everybody</p>', $public->text);

        $response = $this->postForm('/admin-club/', ['message' => '<p>For the staff</p>'], $staff);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/admin-club/', $response->headers->get('Location'));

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

        $this->postForm('/guestbook/clean', ['period' => '2', 'confirmed' => '1'], $moderator);
        self::assertTrue(GuestbookEntry::query()->sole()->adm, 'Only the club entry survives a clean of the public guestbook.');

        Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'Public again', 'time' => time()]);
        $response = $this->postForm('/admin-club/clean', ['period' => '2', 'confirmed' => '1'], $moderator);
        self::assertSame('/admin-club/', $response->headers->get('Location'));
        self::assertFalse(GuestbookEntry::query()->sole()->adm, 'Only the public entry survives a clean of the club.');
    }

    public function testTheStaffEditsAnEntryOfTheClub(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Draft', 'time' => time()]);

        $base = '/admin-club/';
        $edit = $base . 'edit/' . $id;
        $cookies = $this->actingAs($moderator);
        $feed = $this->page($base, $cookies);
        self::assertNotNull($feed->querySelector('[data-guestbook-form][action="/admin-club/"]'));
        self::assertNotNull($feed->querySelector('form[action="/admin-club/clean"]'));
        self::assertNotNull($feed->querySelector('a[href="' . $edit . '"]'));
        self::assertNotNull($feed->querySelector('form[action="/admin-club/delpost/' . $id . '"]'));

        $form = $this->page($edit, $cookies);
        self::assertNotNull($form->querySelector('form[action="' . $edit . '"]'));
        self::assertNotNull($form->querySelector('a[href="/admin-club/#guestbook-entry-' . $id . '"]'));

        $response = $this->postForm($edit . '?id=0', ['message' => 'Polished'], $moderator);
        self::assertSame('/admin-club/', $response->headers->get('Location'));

        self::assertSame('Polished', (string) GuestbookEntry::query()->findOrFail($id)->getRawOriginal('text'));
    }

    public function testTheStaffDeletesAnEntryOfTheClub(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Secret', 'time' => time()]);

        $response = $this->postForm('/admin-club/delpost/' . $id, ['confirmed' => '1'], $moderator);

        self::assertSame('/admin-club/', $response->headers->get('Location'));
        self::assertNull(GuestbookEntry::query()->find($id));
    }

    public function testAnEntryCannotBeManagedThroughTheOtherFeed(): void
    {
        $staff = FunctionalUserFactory::createSupervisor();
        $cookies = $this->actingAs($staff);
        $publicId = Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => 'Public']);
        $clubId = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Private', 'time' => time()]);

        foreach (['/guestbook/' => $clubId, '/admin-club/' => $publicId] as $base => $id) {
            $edit = $base . 'edit/' . $id;
            self::assertSame(404, $this->handleRequest($edit, cookies: $cookies)->getStatusCode());
            self::assertSame(404, $this->postForm($edit, ['message' => 'Changed'], $staff)->getStatusCode());
            self::assertSame(404, $this->postForm($base . 'delpost/' . $id, ['confirmed' => '1'], $staff)->getStatusCode());
        }

        self::assertSame('Public', GuestbookEntry::query()->findOrFail($publicId)->text);
        self::assertSame('Private', GuestbookEntry::query()->findOrFail($clubId)->text);
    }

    public function testEntryManagePermissionDoesNotGrantAccessToClubRecords(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([GuestbookPermissions::ENTRY_MANAGE]);
        $cookies = $this->actingAs($moderator);
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Private', 'time' => time()]);

        foreach (['/guestbook/', '/admin-club/'] as $base) {
            $edit = $base . 'edit/' . $id;
            self::assertSame(404, $this->handleRequest($edit, cookies: $cookies)->getStatusCode());
            self::assertSame(404, $this->postForm($edit, ['message' => 'Changed'], $moderator)->getStatusCode());
            self::assertSame(404, $this->postForm($base . 'delpost/' . $id, ['confirmed' => '1'], $moderator)->getStatusCode());
        }
        self::assertSame(404, $this->handleRequest('/guestbook/entry/' . $id, cookies: $cookies)->getStatusCode());
        self::assertSame('Private', GuestbookEntry::query()->findOrFail($id)->text);
    }

    public function testOnlyTheClubViewPermissionIsNeededToReadTheClub(): void
    {
        RolePermission::query()->where('permission', GuestbookPermissions::VIEW)->delete();
        $id = Fixture::insert('guest', ['adm' => 1, 'name' => 'Admin', 'text' => 'Private', 'time' => time()]);
        $cookies = $this->actingAs(FunctionalUserFactory::createWithPermissions([GuestbookPermissions::ADMIN_CLUB_VIEW]));

        self::assertStringContainsString('Private', $this->feedText('/admin-club/', $cookies));
        self::assertSame('', $this->feedText('/guestbook/', $cookies));
        self::assertNotNull($this->page('/admin-club/', $cookies)->querySelector('[data-site-menu] a[href="/admin-club/"]'));
        $link = $this->handleRequest('/guestbook/entry/' . $id, cookies: $cookies);
        self::assertSame('/admin-club/#guestbook-entry-' . $id, $link->headers->get('Location'));
    }

    public function testARequestToThePublicFeedDoesNotConsumeClubPostFeedback(): void
    {
        $cookies = $this->actingAs(FunctionalUserFactory::createSupervisor());
        $live = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];

        $sent = $this->handleRequest(
            uri: '/admin-club/',
            method: 'POST',
            parameters: $this->withCsrfToken(['message' => '<p>From the club tab</p>']),
            server: $live,
            cookies: $cookies,
        );
        self::assertSame('/admin-club/', $sent->headers->get('Location'));

        $public = $this->page('/guestbook/', $cookies);
        self::assertNull($public->querySelector('#guestbook-feed [data-toast]'));
        self::assertNull($public->querySelector('[data-guestbook-added]'));

        $response = $this->handleRequest('/admin-club/', server: $live, cookies: $cookies);
        $club = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        self::assertNotNull($club->querySelector('#guestbook-feed [data-toast]'));
        self::assertNotNull($club->querySelector('[data-guestbook-added]'));
    }

    public function testClubModerationRoutesAreDisplayedAsThePublicGuestbookInOnlineLists(): void
    {
        $formatter = $this->container()->get(UserPlaceFormatterInterface::class);

        $guestbook = (string) $formatter->format('/guestbook/');
        self::assertSame($guestbook, (string) $formatter->format('/admin-club/edit/10'));
        self::assertSame($guestbook, (string) $formatter->format('/admin-club/delpost/10'));
    }

    public function testTheOldSwitchingRouteIsGone(): void
    {
        $staff = FunctionalUserFactory::createSupervisor();
        $cookies = $this->actingAs($staff);
        foreach (['/guestbook/ga', '/guestbook/ga?do=set'] as $path) {
            self::assertSame(404, $this->handleRequest($path)->getStatusCode());
            self::assertSame(404, $this->handleRequest($path, cookies: $cookies)->getStatusCode());
            self::assertSame(405, $this->postForm($path, [], $staff)->getStatusCode());
        }
    }

    /** @param array<string, string> $cookies */
    private function feedText(string $url, array $cookies): string
    {
        return (string) $this->page($url, $cookies)->querySelector('#guestbook')?->textContent;
    }

    /** @param array<string, string> $cookies */
    private function page(string $url, array $cookies = []): HTMLDocument
    {
        $response = $this->handleRequest($url, cookies: $cookies, catch: false);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
