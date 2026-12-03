<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use RuntimeException;

final class EloquentDialogRepository implements DialogRepositoryInterface
{
    private const int PAGE_SIZE = 30;

    public function listFor(int $userId, int $page): array
    {
        return Capsule::table('mail_dialog_members as member')
            ->join('mail_dialogs as dialog', 'dialog.id', '=', 'member.dialog_id')
            ->join('mail_messages as latest', 'latest.id', '=', 'member.last_message_id')
            ->join('users as peer', static function (JoinClause $join) use ($userId): void {
                $join->whereRaw('peer.id = CASE WHEN dialog.first_user_id = ? THEN dialog.second_user_id ELSE dialog.first_user_id END', [$userId]);
            })
            ->where('member.user_id', $userId)
            ->select(['peer.id', 'peer.name', 'latest.text', 'latest.deleted_at', 'latest.sent_at', 'member.unread_count as unread'])
            ->orderByDesc('member.last_message_id')
            ->offset(($page - 1) * self::PAGE_SIZE)
            ->limit(self::PAGE_SIZE + 1)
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
            ->limit(self::PAGE_SIZE + 1)
            ->get(['message.*', 'peer.last_read_message_id as peer_read_id'])
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    public function visibleRange(int $userId, int $peerId): array
    {
        // Ordered single rows rather than MIN/MAX: the index on (dialog_id, id) is walked from
        // the end and stops at the first visible message instead of reading the whole history.
        $first = $this->between($userId, $peerId)->orderBy('message.id')->value('message.id');
        $last = $this->between($userId, $peerId)->orderByDesc('message.id')->value('message.id');

        return [
            'first' => $first === null ? null : (int) $first,
            'last'  => $last === null ? null : (int) $last,
        ];
    }

    public function latestIncoming(int $userId, int $peerId): ?int
    {
        $id = $this->between($userId, $peerId)
            ->where('message.author_id', '!=', $userId)
            ->whereNull('message.deleted_at')
            ->max('message.id');

        return $id === null ? null : (int) $id;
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

            $messageId = (int) Capsule::table('mail_messages')->insertGetId([
                'dialog_id' => $dialogId,
                'author_id' => $authorId,
                'text'      => $text,
                'sent_at'   => $sentAt,
                'file_id'   => $fileId,
            ]);

            // A new message is visible to both participants and unread for the recipient.
            $raw = Capsule::connection();
            Capsule::table('mail_dialog_members')->where('dialog_id', $dialogId)->update([
                'last_message_id' => $messageId,
                'unread_count'    => $raw->raw('CASE WHEN user_id = ' . $authorId . ' THEN unread_count ELSE unread_count + 1 END'),
                'revision'        => $raw->raw('revision + 1'),
            ]);

            return $messageId;
        }, 3);
    }

    public function markRead(int $dialogId, int $userId, int $messageId): void
    {
        Capsule::connection()->transaction(function () use ($dialogId, $userId, $messageId): void {
            // Serialized with appends, so the unread count is worked out from the full history.
            Capsule::table('mail_dialogs')->where('id', $dialogId)->lockForUpdate()->first();

            $moved = $this->member($dialogId, $userId)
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

            if ($moved > 0) {
                $this->refresh($dialogId, $userId);
                // The author sees the message read.
                $this->touch($dialogId);
            }
        }, 3);
    }

    public function counts(int $userId): array
    {
        $state = Capsule::table('mail_dialog_members')
            ->where('user_id', $userId)
            ->whereNotNull('last_message_id')
            ->selectRaw('COUNT(*) AS dialogs, COALESCE(SUM(unread_count), 0) AS unread')
            ->first();
        $files = $this->visibleMessages($userId)
            ->whereNotNull('message.file_id')
            ->whereNull('message.deleted_at')
            ->count();

        return [
            'dialogs' => (int) ($state->dialogs ?? 0),
            'unread'  => (int) ($state->unread ?? 0),
            'files'   => $files,
        ];
    }

    public function unreadCount(int $userId): int
    {
        return (int) Capsule::table('mail_dialog_members')->where('user_id', $userId)->sum('unread_count');
    }

    public function changesCursor(int $userId): string
    {
        $state = Capsule::table('mail_dialog_members')
            ->where('user_id', $userId)
            ->selectRaw('COUNT(*) AS dialogs, COALESCE(SUM(revision), 0) AS revision, COALESCE(MAX(dialog_id), 0) AS latest')
            ->first();

        return ($state->dialogs ?? 0) . '.' . ($state->revision ?? 0) . '.' . ($state->latest ?? 0);
    }

    public function attachments(int $userId, int $limit, int $offset): array
    {
        return $this->visibleMessages($userId)
            ->join('users as author', 'author.id', '=', 'message.author_id')
            ->whereNotNull('message.file_id')
            ->whereNull('message.deleted_at')
            ->orderByDesc('message.id')
            ->limit($limit)
            ->offset($offset)
            ->get(['message.id', 'message.file_id', 'message.author_id', 'message.download_count', 'author.name'])
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    public function visibleIdForLegacy(int $userId, int $legacyId): ?int
    {
        $id = $this->visibleMessages($userId)->where('message.legacy_id', $legacyId)->value('message.id');

        return $id === null ? null : (int) $id;
    }

    public function attachmentId(int $userId, int $messageId): ?int
    {
        $id = $this->visibleMessages($userId)
            ->where('message.id', $messageId)
            ->whereNull('message.deleted_at')
            ->value('message.file_id');

        return $id === null ? null : (int) $id;
    }

    public function countDownload(int $messageId): void
    {
        Capsule::table('mail_messages')->where('id', $messageId)->increment('download_count');
    }

    public function dialogIdFor(int $userId, int $peerId): ?int
    {
        $id = Capsule::table('mail_dialogs')
            ->where('first_user_id', min($userId, $peerId))
            ->where('second_user_id', max($userId, $peerId))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function hide(int $userId, int $peerId, int $messageId): bool
    {
        return $this->mutateMessage($userId, $peerId, $messageId, function (object $message, int $dialogId) use ($userId, $messageId): bool {
            Capsule::table('mail_hidden_messages')->insertOrIgnore(['message_id' => $messageId, 'user_id' => $userId]);
            $this->refresh($dialogId, $userId);

            return true;
        });
    }

    public function edit(int $userId, int $peerId, int $messageId, string $text): bool
    {
        return $this->changeAuthoredMessage($userId, $peerId, $messageId, ['text' => $text, 'edited_at' => time()]);
    }

    public function deleteForEveryone(int $userId, int $peerId, int $messageId): bool
    {
        return $this->changeAuthoredMessage($userId, $peerId, $messageId, ['deleted_at' => time(), 'text' => '']);
    }

    /** @param array<string, int|string> $values */
    private function changeAuthoredMessage(int $userId, int $peerId, int $messageId, array $values): bool
    {
        return $this->mutateMessage($userId, $peerId, $messageId, function (object $message, int $dialogId) use ($userId, $messageId, $values): bool {
            if ((int) $message->author_id !== $userId || $message->deleted_at !== null || ! MessagePolicy::canChange((int) $message->sent_at, time())) {
                return false;
            }

            Capsule::table('mail_messages')->where('id', $messageId)->update($values);
            // A deleted message no longer counts as unread for the recipient.
            $this->refresh($dialogId);

            return true;
        });
    }

    /** @param callable(object, int): bool $operation */
    private function mutateMessage(int $userId, int $peerId, int $messageId, callable $operation): bool
    {
        $dialogId = $this->dialogIdFor($userId, $peerId);
        if ($dialogId === null) {
            return false;
        }

        return Capsule::connection()->transaction(function () use ($dialogId, $userId, $messageId, $operation): bool {
            Capsule::table('mail_dialogs')->where('id', $dialogId)->lockForUpdate()->first();
            $message = $this->visibleMessages($userId)
                ->where('message.dialog_id', $dialogId)
                ->where('message.id', $messageId)
                ->first(['message.author_id', 'message.deleted_at', 'message.sent_at']);

            return $message !== null && $operation($message, $dialogId);
        }, 3);
    }

    public function removeFor(int $userId): array
    {
        $ids = Capsule::table('mail_dialogs')
            ->where('first_user_id', $userId)
            ->orWhere('second_user_id', $userId)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->all();
        $files = Capsule::table('mail_messages')->whereIn('dialog_id', $ids)->whereNotNull('file_id')->pluck('file_id');
        Capsule::table('mail_dialogs')->whereIn('id', $ids)->delete();

        return $files->map(static fn (mixed $id): int => (int) $id)->all();
    }

    public function clear(int $dialogId, int $userId): void
    {
        Capsule::connection()->transaction(function () use ($dialogId, $userId): void {
            // Serialize against appends so the cutoff includes exactly the history at the time of clearing.
            Capsule::table('mail_dialogs')->where('id', $dialogId)->lockForUpdate()->first();

            $latestId = Capsule::table('mail_messages')->where('dialog_id', $dialogId)->max('id');
            if ($latestId !== null) {
                $this->member($dialogId, $userId)->update([
                    'cleared_through_message_id' => $latestId,
                    'last_message_id'            => null,
                    'unread_count'               => 0,
                    'revision'                   => Capsule::connection()->raw('revision + 1'),
                ]);
            }
        }, 3);
    }

    /**
     * Works the list state of the participants out again after their visible history changed:
     * the latest visible message, the unread count, and a new revision.
     */
    private function refresh(int $dialogId, ?int $userId = null): void
    {
        $visible = 'message.dialog_id = mail_dialog_members.dialog_id'
            . ' AND message.id > COALESCE(mail_dialog_members.cleared_through_message_id, 0)'
            . ' AND NOT EXISTS (SELECT 1 FROM mail_hidden_messages hidden'
            . ' WHERE hidden.message_id = message.id AND hidden.user_id = mail_dialog_members.user_id)';
        $raw = Capsule::connection();

        Capsule::table('mail_dialog_members')
            ->where('dialog_id', $dialogId)
            ->when($userId !== null, static fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->update([
                'last_message_id' => $raw->raw('(SELECT message.id FROM mail_messages message WHERE ' . $visible . ' ORDER BY message.id DESC LIMIT 1)'),
                'unread_count'    => $raw->raw(
                    '(SELECT COUNT(*) FROM mail_messages message WHERE ' . $visible
                    . ' AND message.author_id <> mail_dialog_members.user_id AND message.deleted_at IS NULL'
                    . ' AND message.id > COALESCE(mail_dialog_members.last_read_message_id, 0))'
                ),
                'revision'        => $raw->raw('revision + 1'),
            ]);
    }

    /** Tells the participants something they see changed, without changing what they see. */
    private function touch(int $dialogId): void
    {
        Capsule::table('mail_dialog_members')
            ->where('dialog_id', $dialogId)
            ->update(['revision' => Capsule::connection()->raw('revision + 1')]);
    }

    private function member(int $dialogId, int $userId): Builder
    {
        return Capsule::table('mail_dialog_members')->where('dialog_id', $dialogId)->where('user_id', $userId);
    }
}
