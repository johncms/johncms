<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use RuntimeException;

final class EloquentDialogRepository implements DialogRepositoryInterface
{
    public function append(int $authorId, int $recipientId, string $text, int $sentAt, ?int $fileId = null): int
    {
        $pair = [
            'first_user_id'  => min($authorId, $recipientId),
            'second_user_id' => max($authorId, $recipientId),
        ];

        return Capsule::connection()->transaction(static function () use ($pair, $authorId, $text, $sentAt, $fileId): int {
            Capsule::table('mail_dialogs')->upsert([$pair], array_keys($pair), ['first_user_id']);

            $dialog = Capsule::table('mail_dialogs')->where($pair)->lockForUpdate()->first();
            if ($dialog === null) {
                throw new RuntimeException('Unable to load the dialogue after creating it.');
            }

            $dialogId = (int) $dialog->id;
            Capsule::table('mail_dialog_members')->insertOrIgnore([
                ['dialog_id' => $dialogId, 'user_id' => $pair['first_user_id']],
                ['dialog_id' => $dialogId, 'user_id' => $pair['second_user_id']],
            ]);

            return (int) Capsule::table('mail_messages')->insertGetId([
                'dialog_id' => $dialogId,
                'author_id' => $authorId,
                'text'      => $text,
                'sent_at'   => $sentAt,
                'file_id'   => $fileId,
            ]);
        }, 3);
    }

    public function markRead(int $dialogId, int $userId, int $messageId): void
    {
        $this->member($dialogId, $userId)
            ->where(static function (Builder $query) use ($messageId): void {
                $query->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId);
            })
            ->where(static function (Builder $query) use ($messageId): void {
                $query->whereNull('cleared_through_message_id')->orWhere('cleared_through_message_id', '<', $messageId);
            })
            ->whereExists(static function (Builder $query) use ($dialogId, $userId, $messageId): void {
                $query->select('id')
                    ->from('mail_messages')
                    ->where('dialog_id', $dialogId)
                    ->where('id', $messageId)
                    ->where('author_id', '!=', $userId)
                    ->whereNull('deleted_at');
            })
            ->whereNotExists(static function (Builder $query) use ($userId, $messageId): void {
                $query->select('message_id')
                    ->from('mail_hidden_messages')
                    ->where('message_id', $messageId)
                    ->where('user_id', $userId);
            })
            ->update(['last_read_message_id' => $messageId]);
    }

    public function clear(int $dialogId, int $userId): void
    {
        Capsule::connection()->transaction(function () use ($dialogId, $userId): void {
            // Serialize against appends so the cutoff includes exactly the history at the time of clearing.
            Capsule::table('mail_dialogs')->where('id', $dialogId)->lockForUpdate()->first();

            $latestId = Capsule::table('mail_messages')->where('dialog_id', $dialogId)->max('id');
            if ($latestId !== null) {
                $this->member($dialogId, $userId)->update(['cleared_through_message_id' => $latestId]);
            }
        }, 3);
    }

    private function member(int $dialogId, int $userId): Builder
    {
        return Capsule::table('mail_dialog_members')->where('dialog_id', $dialogId)->where('user_id', $userId);
    }
}
