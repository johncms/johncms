<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Notifications;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\MailMessageRepositoryInterface;
use Johncms\Notifications\SystemNotification;
use Johncms\Notifications\SystemNotificationProviderInterface;

/**
 * The letters of the visitor not read yet — the same ones the inbox calls new.
 */
final readonly class NewMailNotificationProvider implements SystemNotificationProviderInterface
{
    public function __construct(
        private CurrentUser $currentUser,
        private MailMessageRepositoryInterface $messages,
        private DialogRepositoryInterface $dialogs,
    ) {
    }

    public function notifications(): iterable
    {
        $userId = $this->currentUser->id();
        $chat = (bool) (config('mail')['chat_enabled'] ?? false);
        $count = $chat ? $this->dialogs->counts($userId)['unread'] : $this->messages->countNewInbox($userId);

        if ($count > 0) {
            yield new SystemNotification('new_mail', d__('mail', 'Mail'), $chat ? '/mail/chat' : '/mail/incoming', $count, icon: 'mail');
        }
    }
}
