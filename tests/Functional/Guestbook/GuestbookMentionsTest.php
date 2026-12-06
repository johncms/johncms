<?php

declare(strict_types=1);

namespace Tests\Functional\Guestbook;

use Johncms\Auth\Authorization\RolePermission;
use Johncms\Mentions\MentionNotifier;
use Johncms\Modules\Guestbook\Application\Services\GuestbookMentions;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;
use Johncms\Notifications\Notification;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An entry naming @login tells the member; a mention in the admin club reaches only those let in.
 */
final class GuestbookMentionsTest extends FunctionalTestCase
{
    private User $writer;
    private User $mentioned;

    protected function setUp(): void
    {
        parent::setUp();

        $this->writer = $this->member('writer');
        $this->mentioned = $this->member('mentioned');
    }

    public function testAnEntryTellsTheMentionedMember(): void
    {
        $response = $this->postForm('/guestbook/', ['message' => '<p>Hello, @mentioned</p>'], $this->writer);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame([$this->mentioned->id], $this->told());
    }

    public function testAMemberWhoMayNotReadTheGuestbookIsNotTold(): void
    {
        RolePermission::query()->where('permission', GuestbookPermissions::VIEW)->delete();
        $reader = $this->member('reader', [GuestbookPermissions::VIEW]);
        $entry = GuestbookEntry::query()->findOrFail(Fixture::insert('guest', [
            'adm'     => 0,
            'user_id' => $this->writer->id,
            'name'    => $this->writer->name,
            'text'    => '<p>@mentioned and @reader, a word</p>',
            'time'    => time(),
        ]));

        $this->handleRequest('/', cookies: $this->actingAs($this->writer));
        $this->container()->get(GuestbookMentions::class)->written($entry);

        self::assertSame([$reader->id], $this->told());
    }

    public function testTooManyMentionsAreRefusedWithTheForm(): void
    {
        $response = $this->withConfig(
            ['johncms' => ['mentions' => ['max_per_text' => 1]]],
            fn () => $this->postForm('/guestbook/', ['message' => '<p>@mentioned @writer @other</p>'], $this->writer),
        );

        self::assertNotSame(302, $response->getStatusCode());
        self::assertSame(0, GuestbookEntry::query()->count());
    }

    public function testTheAdminClubIsMentionedOnlyToThoseLetIn(): void
    {
        $staff = $this->member('staff', [GuestbookPermissions::ADMIN_CLUB_VIEW]);
        $entry = GuestbookEntry::query()->findOrFail(Fixture::insert('guest', [
            'adm'     => 1,
            'user_id' => $this->writer->id,
            'name'    => $this->writer->name,
            'text'    => '<p>@mentioned and @staff, a word</p>',
            'time'    => time(),
        ]));

        $this->handleRequest('/', cookies: $this->actingAs($this->writer));
        $this->container()->get(GuestbookMentions::class)->written($entry);

        self::assertSame([$staff->id], $this->told());
    }

    public function testADeletedEntryTakesTheMentionBack(): void
    {
        $this->postForm('/guestbook/', ['message' => '<p>Hello, @mentioned</p>'], $this->writer);
        $entry = GuestbookEntry::query()->sole();

        $this->container()->get(GuestbookMentions::class)->withdrawn([$entry->id]);

        self::assertSame([], $this->told());
    }

    /** @return list<int> */
    private function told(): array
    {
        return Notification::query()
            ->withoutGlobalScope('access')
            ->where('module', MentionNotifier::MODULE)
            ->pluck('user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }

    /** @param list<string> $permissions */
    private function member(string $login, array $permissions = []): User
    {
        $attributes = ['name' => ucfirst($login), 'name_lat' => $login, 'datereg' => time() - 2 * 86400];

        return $permissions === []
            ? FunctionalUserFactory::create($attributes)
            : FunctionalUserFactory::createWithPermissions($permissions, $attributes);
    }
}
