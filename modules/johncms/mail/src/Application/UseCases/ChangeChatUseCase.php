<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Mail\Application\Exceptions\ChangeMessageException;
use Johncms\Modules\Mail\Domain\MessageAction;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;

final readonly class ChangeChatUseCase
{
    public function __construct(
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /** @throws ChangeMessageException */
    public function execute(int $peerId, MessageAction $action, int $messageId = 0, string $text = ''): void
    {
        $userId = $this->currentUser->id();
        $dialogId = $this->dialogs->findDialogId($userId, $peerId) ?? throw ChangeMessageException::notFound();

        if ($action === MessageAction::Clear) {
            $this->dialogs->clear($dialogId, $userId);

            return;
        }

        $text = trim($text);
        if ($action === MessageAction::Edit) {
            $this->ensureValidText($text);
        }

        $this->transactions->run(function () use ($dialogId, $userId, $messageId, $action, $text): void {
            $this->dialogs->lock($dialogId);
            $message = $this->dialogs->findVisibleMessage($dialogId, $userId, $messageId)
                ?? throw ChangeMessageException::notFound();

            if ($action === MessageAction::Hide) {
                $this->dialogs->hide($dialogId, $userId, $message->id);

                return;
            }

            $now = time();
            if (! MessagePolicy::isAuthor($message, $userId)) {
                throw ChangeMessageException::notFound();
            }
            if (! MessagePolicy::withinEditWindow($message, $now)) {
                throw ChangeMessageException::expired();
            }

            if ($action === MessageAction::Edit) {
                $this->dialogs->updateText($dialogId, $message->id, $text, $now);
            } else {
                $this->dialogs->markDeleted($dialogId, $message->id, $now);
            }
        });
    }

    private function ensureValidText(string $text): void
    {
        if ($text === '') {
            throw ChangeMessageException::invalidText(__('Message cannot be empty'));
        }

        if (mb_strlen($text) > MessagePolicy::MAX_LENGTH) {
            throw ChangeMessageException::invalidText(
                sprintf(__('The message is too long: at most %d characters.'), MessagePolicy::MAX_LENGTH)
            );
        }
    }
}
