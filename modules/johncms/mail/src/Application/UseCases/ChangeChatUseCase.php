<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;

final readonly class ChangeChatUseCase
{
    public function __construct(private CurrentUser $currentUser, private DialogRepositoryInterface $dialogs)
    {
    }

    public function execute(int $peerId, int $messageId, string $action, string $text): bool
    {
        $userId = $this->currentUser->id();

        return match ($action) {
            'hide' => $this->dialogs->hide($userId, $peerId, $messageId),
            'edit' => trim($text) !== '' && mb_strlen(trim($text)) <= MessagePolicy::MAX_LENGTH && $this->dialogs->edit($userId, $peerId, $messageId, trim($text)),
            'delete' => $this->dialogs->deleteForEveryone($userId, $peerId, $messageId),
            'clear' => $this->clear($userId, $peerId),
            default => false,
        };
    }

    private function clear(int $userId, int $peerId): bool
    {
        $dialogId = $this->dialogs->dialogIdFor($userId, $peerId);
        if ($dialogId === null) {
            return false;
        }

        $this->dialogs->clear($dialogId, $userId);

        return true;
    }
}
