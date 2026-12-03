<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Johncms\Modules\Mail\Domain\DTO\DialogMessageDTO;
use Johncms\Modules\Mail\Domain\DTO\DialogSummaryDTO;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use RuntimeException;

final class EloquentDialogRepository implements DialogRepositoryInterface
{
    private const array MESSAGE_COLUMNS = [
        'message.id',
        'message.dialog_id',
        'message.author_id',
        'message.text',
        'message.sent_at',
        'message.edited_at',
        'message.deleted_at',
        'message.file_id',
    ];

    public function findDialogId(int $userId, int $peerId): ?int
    {
        $id = Capsule::table('mail_dialogs')
            ->where('first_user_id', min($userId, $peerId))
            ->where('second_user_id', max($userId, $peerId))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function getList(int $userId, int $offset, int $limit): array
    {
        return Capsule::table('mail_dialog_members as member')
            ->join('mail_dialogs as dialog', 'dialog.id', '=', 'member.dialog_id')
            ->join('mail_messages as message', 'message.id', '=', 'member.last_message_id')
            ->join('mail_dialog_members as other', static function (JoinClause $join) use ($userId): void {
                $join->on('other.dialog_id', '=', 'member.dialog_id')->where('other.user_id', '!=', $userId);
            })
            ->join('users as peer', 'peer.id', '=', 'other.user_id')
            ->where('member.user_id', $userId)
            ->orderByDesc('member.last_message_id')
            ->offset($offset)
            ->limit($limit)
            ->get([
                ...self::MESSAGE_COLUMNS,
                'member.unread_count',
                'other.last_read_message_id as peer_read_id',
                'peer.id as peer_id',
                'peer.name as peer_name',
                'peer.lastdate as peer_last_seen',
            ])
            ->map(fn (object $row): DialogSummaryDTO => new DialogSummaryDTO(
                peerId: (int) $row->peer_id,
                peerName: (string) $row->peer_name,
                peerLastSeen: (int) $row->peer_last_seen,
                lastMessage: $this->message($row),
                unread: (int) $row->unread_count,
                peerReadId: (int) $row->peer_read_id,
            ))
            ->values()
            ->all();
    }

    public function getHistory(int $dialogId, int $userId, int $before, int $from, int $limit): array
    {
        return $this->visibleIn($dialogId, $userId)
            ->when($before > 0, static fn (Builder $query): Builder => $query->where('message.id', '<', $before))
            ->when($from > 0, static fn (Builder $query): Builder => $query->where('message.id', '>=', $from))
            ->orderBy('message.id', $from > 0 ? 'asc' : 'desc')
            ->limit($limit)
            ->get(self::MESSAGE_COLUMNS)
            ->map($this->message(...))
            ->values()
            ->all();
    }

    public function visibleRange(int $dialogId, int $userId): array
    {
        // Ordered single rows rather than MIN/MAX: the index on (dialog_id, id) is walked from
        // either end and stops at the first visible message instead of reading the whole history.
        $first = $this->visibleIn($dialogId, $userId)->orderBy('message.id')->value('message.id');
        $last = $this->visibleIn($dialogId, $userId)->orderByDesc('message.id')->value('message.id');

        return [
            'first' => $first === null ? null : (int) $first,
            'last'  => $last === null ? null : (int) $last,
        ];
    }

    public function latestIncoming(int $dialogId, int $userId): ?int
    {
        $id = $this->incoming($dialogId, $userId)->orderByDesc('message.id')->value('message.id');

        return $id === null ? null : (int) $id;
    }

    public function firstUnread(int $dialogId, int $userId): ?int
    {
        $id = $this->incoming($dialogId, $userId)
            ->whereRaw('message.id > COALESCE(member.last_read_message_id, 0)')
            ->orderBy('message.id')
            ->value('message.id');

        return $id === null ? null : (int) $id;
    }

    public function readBoundary(int $dialogId, int $userId): ?int
    {
        $id = $this->member($dialogId, $userId)->value('last_read_message_id');

        return $id === null ? null : (int) $id;
    }

    public function findVisibleMessage(int $dialogId, int $userId, int $messageId): ?DialogMessageDTO
    {
        $row = $this->visibleIn($dialogId, $userId)->where('message.id', $messageId)->first(self::MESSAGE_COLUMNS);

        return $row === null ? null : $this->message($row);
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
            $this->lock($dialogId);

            if ($this->incoming($dialogId, $userId)->where('message.id', $messageId)->doesntExist()) {
                return;
            }

            $moved = $this->member($dialogId, $userId)
                ->where(static function (Builder $query) use ($messageId): void {
                    $query->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId);
                })
                ->update(['last_read_message_id' => $messageId]);

            if ($moved > 0) {
                $this->refresh($dialogId, $userId);
                // The author sees the message read.
                $this->touch($dialogId);
            }
        }, 3);
    }

    public function lock(int $dialogId): void
    {
        Capsule::table('mail_dialogs')->where('id', $dialogId)->lockForUpdate()->first();
    }

    public function updateText(int $dialogId, int $messageId, string $text, int $editedAt): void
    {
        Capsule::table('mail_messages')->where('id', $messageId)->update(['text' => $text, 'edited_at' => $editedAt]);
        $this->touch($dialogId);
    }

    public function markDeleted(int $dialogId, int $messageId, int $deletedAt): void
    {
        Capsule::table('mail_messages')->where('id', $messageId)->update(['deleted_at' => $deletedAt, 'text' => '']);
        // A deleted message no longer counts as unread for the recipient.
        $this->refresh($dialogId);
    }

    public function hide(int $dialogId, int $userId, int $messageId): void
    {
        Capsule::table('mail_hidden_messages')->insertOrIgnore(['message_id' => $messageId, 'user_id' => $userId]);
        $this->refresh($dialogId, $userId);
    }

    public function clear(int $dialogId, int $userId): void
    {
        Capsule::connection()->transaction(function () use ($dialogId, $userId): void {
            // Serialize against appends so the cutoff includes exactly the history at the time of clearing.
            $this->lock($dialogId);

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
            ->join('mail_dialog_members as peer_member', static function (JoinClause $join) use ($userId): void {
                $join->on('peer_member.dialog_id', '=', 'message.dialog_id')->where('peer_member.user_id', '<>', $userId);
            })
            ->join('users as peer', 'peer.id', '=', 'peer_member.user_id')
            ->whereNotNull('message.file_id')
            ->whereNull('message.deleted_at')
            ->orderByDesc('message.id')
            ->limit($limit)
            ->offset($offset)
            ->get([
                'message.id',
                'message.file_id',
                'message.author_id',
                'message.download_count',
                'author.name',
                'peer.id as peer_id',
                'peer.name as peer_name',
            ])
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

    private function message(object $row): DialogMessageDTO
    {
        return new DialogMessageDTO(
            id: (int) $row->id,
            dialogId: (int) $row->dialog_id,
            authorId: (int) $row->author_id,
            text: (string) $row->text,
            sentAt: (int) $row->sent_at,
            editedAt: $row->edited_at === null ? null : (int) $row->edited_at,
            deletedAt: $row->deleted_at === null ? null : (int) $row->deleted_at,
            fileId: $row->file_id === null ? null : (int) $row->file_id,
        );
    }

    /** Messages of the conversation the participant can see. */
    private function visibleIn(int $dialogId, int $userId): Builder
    {
        return $this->visibleMessages($userId)->where('message.dialog_id', $dialogId);
    }

    /** Visible messages of the conversation written by the other participant and not deleted. */
    private function incoming(int $dialogId, int $userId): Builder
    {
        return $this->visibleIn($dialogId, $userId)
            ->where('message.author_id', '!=', $userId)
            ->whereNull('message.deleted_at');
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
