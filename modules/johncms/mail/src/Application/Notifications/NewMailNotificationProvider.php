<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Notifications;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Notifications\SystemNotification;
use Johncms\Notifications\SystemNotificationProviderInterface;

/**
 * The messages of the visitor's conversations not read yet.
 */
final readonly class NewMailNotificationProvider implements SystemNotificationProviderInterface
{
    public function __construct(
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogs,
    ) {
    }

    public function notifications(): iterable
    {
        $count = $this->dialogs->unreadCount($this->currentUser->id());

        if ($count > 0) {
            yield new SystemNotification('new_mail', d__('mail', 'Messages'), '/mail', $count, icon: 'mail');
        }
    }
}
