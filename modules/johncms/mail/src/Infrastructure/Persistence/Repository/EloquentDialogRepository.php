<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use RuntimeException;

final class EloquentDialogRepository implements DialogRepositoryInterface
{
    public function listFor(int $userId, int $page): array
    {
        $visible = $this->visibleMessages($userId)
            ->selectRaw('MAX(message.id)')
            ->whereColumn('member.dialog_id', 'dialog.id');
        $unread = $this->visibleMessages($userId)
            ->selectRaw('COUNT(*)')
            ->whereColumn('member.dialog_id', 'dialog.id')
            ->where('message.author_id', '!=', $userId)
            ->whereNull('message.deleted_at')
            ->whereRaw('message.id > COALESCE(member.last_read_message_id, 0)');

        return Capsule::table('mail_dialogs as dialog')
            ->join('mail_messages as latest', 'latest.dialog_id', '=', 'dialog.id')
            ->join('users as peer', static function (JoinClause $join) use ($userId): void {
                $join->whereRaw('peer.id = CASE WHEN dialog.first_user_id = ? THEN dialog.second_user_id ELSE dialog.first_user_id END', [$userId]);
            })
            ->where('latest.id', '=', $visible)
            ->select(['peer.id', 'peer.name', 'latest.text', 'latest.deleted_at', 'latest.sent_at'])
            ->selectSub($unread, 'unread')
            ->orderByDesc('latest.id')
            ->forPage($page, 30)
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    public function history(int $userId, int $peerId, int $before, int $from): array
    {
        return $this->between($userId, $peerId)
            ->join('mail_dialog_members as peer', static function (JoinClause $join) use ($peerId): void {
                $join->on('peer.dialog_id', '=', 'dialog.id')->where('peer.user_id', $peerId);
            })
            ->when($before > 0, static fn (Builder $query): Builder => $query->where('message.id', '<', $before))
            ->when($from > 0, static fn (Builder $query): Builder => $query->where('message.id', '>=', $from))
            ->orderBy('message.id', $from > 0 ? 'asc' : 'desc')
            ->limit(31)
            ->get(['message.*', 'peer.last_read_message_id as peer_read_id'])
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    public function firstUnread(int $userId, int $peerId): ?int
    {
        $id = $this->between($userId, $peerId)
            ->where('message.author_id', '!=', $userId)
            ->whereNull('message.deleted_at')
            ->whereRaw('message.id > COALESCE(member.last_read_message_id, 0)')
            ->min('message.id');

        return $id === null ? null : (int) $id;
    }

    private function between(int $userId, int $peerId): Builder
    {
        return $this->visibleMessages($userId)
            ->join('mail_dialogs as dialog', 'dialog.id', '=', 'message.dialog_id')
            ->where('dialog.first_user_id', min($userId, $peerId))
            ->where('dialog.second_user_id', max($userId, $peerId));
    }

    private function visibleMessages(int $userId): Builder
    {
        return Capsule::table('mail_messages as message')
            ->join('mail_dialog_members as member', 'member.dialog_id', '=', 'message.dialog_id')
            ->where('member.user_id', $userId)
            ->whereRaw('message.id > COALESCE(member.cleared_through_message_id, 0)')
            ->whereNotExists(static function (Builder $query) use ($userId): void {
                $query->select('hidden.message_id')
                    ->from('mail_hidden_messages as hidden')
                    ->whereColumn('hidden.message_id', 'message.id')
                    ->where('hidden.user_id', $userId);
            });
    }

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
