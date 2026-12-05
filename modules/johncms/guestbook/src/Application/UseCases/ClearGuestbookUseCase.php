<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\EditorUploads\EditorUploads;
use Johncms\Modules\Guestbook\Application\Reactions\GuestbookEntryReactionSubject;
use Johncms\Modules\Guestbook\Application\Services\GuestbookMentions;
use Johncms\Modules\Guestbook\Application\Services\GuestbookReplyNotifier;
use Johncms\Modules\Guestbook\Application\Uploads\GuestbookEditorUploads;
use Johncms\Modules\Guestbook\Domain\Enums\ClearGuestbookPeriod;
use Johncms\Modules\Guestbook\Domain\Repository\GuestbookEntryRepositoryInterface;
use Johncms\Reactions\Application\ReactionsService;

final readonly class ClearGuestbookUseCase
{
    public function __construct(
        private GuestbookEntryRepositoryInterface $repository,
        private EditorUploads $uploads,
        private TransactionManagerInterface $transactions,
        private GuestbookReplyNotifier $replyNotifier,
        private GuestbookMentions $mentions,
        private ReactionsService $reactions,
    ) {
    }

    /** The entries of the period go with their pictures and the notifications they answered with; the files are removed once the deletion commits. */
    public function execute(bool $adminClub, ClearGuestbookPeriod $period): void
    {
        $maxAge = $period->maxAge();
        $olderThan = $maxAge !== null ? time() - $maxAge : null;

        $this->transactions->run(function () use ($adminClub, $olderThan): void {
            $ids = $this->repository->getIdsToClear($adminClub, $olderThan);
            foreach (array_chunk($ids, 500) as $chunk) {
                $this->repository->deleteByIds($chunk);
                $this->uploads->detach(GuestbookEditorUploads::OWNER_TYPE, $chunk);
                $this->replyNotifier->withdrawn($chunk);
                $this->mentions->withdrawn($chunk);
                $this->reactions->deleteForSubjects(GuestbookEntryReactionSubject::TYPE, $chunk);
            }
        });
    }
}
