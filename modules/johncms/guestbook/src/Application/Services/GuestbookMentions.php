<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Services;

use Johncms\Auth\Identity;
use Johncms\Mentions\MentionNotifier;
use Johncms\Mentions\MentionPlace;
use Johncms\Modules\Guestbook\Application\Access\GuestbookAccess;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;

/**
 * The mentions of the guestbook: an entry tells the members it names, and a deleted entry takes
 * that back. A mention reaches only those who read the feed of the entry: the guestbook, or the
 * admin club.
 */
final readonly class GuestbookMentions
{
    public const string EVENT = 'guestbook';

    public function __construct(
        private MentionNotifier $notifier,
        private GuestbookAccess $access,
    ) {
    }

    /**
     * @param string    $previousHtml The text before an edit: only the people it adds are told.
     * @param list<int> $alreadyTold  Members told of the entry otherwise (the author it answers).
     */
    public function written(GuestbookEntry $entry, string $previousHtml = '', array $alreadyTold = []): void
    {
        $adminClub = (bool) $entry->adm;

        $this->notifier->notify(
            place: new MentionPlace(
                event: self::EVENT,
                entityId: $entry->id,
                title: $adminClub ? d__('guestbook', 'Admin Club') : d__('guestbook', 'Guestbook'),
                url: '/guestbook/entry/' . $entry->id,
                thread: $adminClub ? 'guestbook_club' : 'guestbook',
                visibleTo: fn (Identity $identity): bool => $this->access->openTo($identity, $adminClub),
            ),
            html: (string) $entry->text,
            previousHtml: $previousHtml,
            alreadyTold: $alreadyTold,
        );
    }

    /** @param list<int> $entryIds */
    public function withdrawn(array $entryIds): void
    {
        if ($entryIds === []) {
            return;
        }

        $this->notifier->withdrawn(self::EVENT, $entryIds);
    }
}
