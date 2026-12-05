<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Reactions;

use Johncms\Modules\Guestbook\Application\Access\GuestbookAccess;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;
use Johncms\Modules\Guestbook\Domain\Repository\GuestbookEntryRepositoryInterface;
use Johncms\Reactions\ReactionSubjectDTO;
use Johncms\Reactions\ReactionSubjectInterface;

/**
 * An entry of the guestbook as its reactions see it. An entry of the admin club is seen by those
 * who read the club; reactions are put by those who may write in the guestbook.
 */
final readonly class GuestbookEntryReactionSubject implements ReactionSubjectInterface
{
    public const string TYPE = 'guestbook';

    /** The bans that close the guestbook: of the whole site and of the guestbook. */
    public const array BANS = [1, 13];

    public function __construct(
        private GuestbookEntryRepositoryInterface $entries,
        private GuestbookAccess $access,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function find(int $id): ?ReactionSubjectDTO
    {
        if (! $this->access->canRead()) {
            return null;
        }

        $entry = $this->entries->find($id);
        if ($entry === null || ($entry->adm && ! $this->access->canReadAdminClub())) {
            return null;
        }

        return new ReactionSubjectDTO(
            type: self::TYPE,
            id: $entry->id,
            ownerId: $entry->user_id > 0 ? $entry->user_id : null,
            // The bans are checked by the reactions themselves.
            open: $this->access->canPost(),
            bans: self::BANS,
            url: self::url($entry),
        );
    }

    public static function url(GuestbookEntry $entry): string
    {
        return '/guestbook/entry/' . $entry->id;
    }
}
