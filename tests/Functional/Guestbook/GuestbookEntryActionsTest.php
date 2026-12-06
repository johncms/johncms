<?php

declare(strict_types=1);

namespace Tests\Functional\Guestbook;

use Dom\Element;
use Dom\HTMLDocument;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The row under an entry: the answer and the quotation for whoever writes, and the menu of the
 * staff with editing, deleting and where the entry came from, as under a comment.
 */
final class GuestbookEntryActionsTest extends FunctionalTestCase
{
    public function testTheStaffActsFromTheMenuOfTheEntryAndSeesItsOriginThere(): void
    {
        $id = Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => '<p>Message</p>', 'time' => time(), 'ip' => 2130706433, 'browser' => 'Test browser']);

        $entry = $this->entry($id, FunctionalUserFactory::createSupervisor());

        $menu = $entry->querySelector('.site-comment__actions details.site-post-menu');
        self::assertNotNull($menu, 'What the staff may do is in one menu at the end of the row.');
        self::assertNotNull($menu->querySelector('a.site-popover__item[href="/guestbook/edit/' . $id . '"]'));
        self::assertNotNull($menu->querySelector('form[action="/guestbook/delpost/' . $id . '"][data-confirm] button.site-popover__item--danger'));
        self::assertStringContainsString('127.0.0.1', $menu->textContent);
        self::assertStringContainsString('Test browser', $menu->textContent);
        self::assertNull($entry->querySelector('.site-comment__actions > a[href^="/guestbook/edit"]'), 'Editing is not a button of the row.');
    }

    public function testAMemberSeesNeitherTheButtonsOfTheStaffNorTheOrigin(): void
    {
        $id = Fixture::insert('guest', ['adm' => 0, 'name' => 'Visitor', 'text' => '<p>Message</p>', 'time' => time(), 'ip' => 2130706433, 'browser' => 'Test browser']);

        $entry = $this->entry($id, FunctionalUserFactory::create());

        self::assertNull($entry->querySelector('a[href^="/guestbook/edit"]'));
        self::assertNull($entry->querySelector('form[action^="/guestbook/delpost/"]'));
        self::assertNull($entry->querySelector('.site-meta'));
        self::assertStringNotContainsString('127.0.0.1', $entry->textContent);
        self::assertNotNull($entry->querySelector('[data-comment-reply]'), 'A member answers the entry of a guest.');
    }

    private function entry(int $id, User $visitor): Element
    {
        $page = HTMLDocument::createFromString((string) $this->handleRequest('/guestbook/', cookies: $this->actingAs($visitor))->getContent(), LIBXML_NOERROR);
        $entry = $page->querySelector('#guestbook-entry-' . $id);
        self::assertNotNull($entry);

        return $entry;
    }
}
