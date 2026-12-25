<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Infrastructure\Persistence\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authorization\UserRole;
use Johncms\Auth\AuthTables;
use Johncms\Database\Query\DailyCounts;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;

class ForumMessageRepository implements ForumMessageRepositoryInterface
{
    public function findById(int $id): ?ForumMessage
    {
        return ForumMessage::query()
            ->users()
            ->with(['files', 'topic'])
            ->find($id);
    }

    public function findTextLocked(int $id): ?string
    {
        $query = ForumMessage::query()->withoutGlobalScope('access')->whereKey($id);
        $query->getQuery()->lockForUpdate();
        $message = $query->first(['id', 'text']);

        return $message === null ? null : (string) $message->getRawOriginal('text');
    }

    public function lockExisting(int $id): bool
    {
        $query = ForumMessage::query()->withoutGlobalScope('access')->whereKey($id);
        $query->getQuery()->lockForUpdate();

        return $query->first(['id']) !== null;
    }

    public function getAnsweredByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var array<int, ForumMessage> $messages */
        $messages = ForumMessage::query()
            ->withoutGlobalScope('access')
            ->whereIn('id', $ids)
            ->get(['id', 'user_id', 'user_name', 'text', 'deleted'])
            ->keyBy('id')
            ->all();

        return $messages;
    }

    public function getIdsByTopicIds(array $topicIds): array
    {
        if ($topicIds === []) {
            return [];
        }

        return array_map(
            intval(...),
            ForumMessage::query()->withoutGlobalScope('access')->whereIn('topic_id', $topicIds)->orderBy('id')->pluck('id')->all()
        );
    }

    public function deleteByTopicId(int $topicId): void
    {
        ForumMessage::query()
            ->withoutGlobalScope('access')
            ->where('topic_id', $topicId)
            ->delete();
    }

    public function save(ForumMessage $message): void
    {
        $message->save();
    }

    public function findLastMessageByUser(int $userId): ?ForumMessage
    {
        return ForumMessage::query()
            ->where('user_id', $userId)
            ->orderByDesc('date')
            ->first();
    }

    public function findLastMessageInTopic(int $topicId, bool $includeDeleted): ?ForumMessage
    {
        $query = ForumMessage::query()
            ->where('topic_id', $topicId);

        if (! $includeDeleted) {
            $query->where(static function ($query): void {
                $query->whereNull('deleted')
                    ->orWhere('deleted', '!=', 1);
            });
        }

        return $query
            ->orderByDesc('date')
            ->first();
    }

    public function findLastByTopicId(int $topicId, bool $includeDeleted): ?ForumMessage
    {
        $query = ForumMessage::query()
            ->where('topic_id', $topicId);

        if (! $includeDeleted) {
            $query->where(static function ($query): void {
                $query->whereNull('deleted')
                    ->orWhere('deleted', '!=', 1);
            });
        }

        return $query
            ->orderByDesc('id')
            ->first();
    }

    public function findFirstByTopicId(int $topicId): ?ForumMessage
    {
        return ForumMessage::query()
            ->where('topic_id', $topicId)
            ->orderBy('id')
            ->first();
    }

    public function findFirstVisibleByTopicId(int $topicId): ?ForumMessage
    {
        $message = ForumMessage::query()
            ->withoutGlobalScope('access')
            ->select(['id', 'topic_id', 'user_id', 'user_name', 'date', 'text'])
            ->where('topic_id', $topicId)
            ->where(static function ($query): void {
                $query->whereNull('deleted')
                    ->orWhere('deleted', '!=', 1);
            })
            ->orderBy('id')
            ->first();

        return $message instanceof ForumMessage ? $message : null;
    }

    public function countVisibleByAuthor(int $userId): int
    {
        return $this->visibleQuery()->where('user_id', $userId)->count();
    }

    public function countVisibleByAuthors(array $userIds): array
    {
        return array_map(
            intval(...),
            $this->visibleQuery()
                ->whereIn('user_id', $userIds)
                ->groupBy('user_id')
                ->selectRaw('user_id, COUNT(*) AS posts')
                ->pluck('posts', 'user_id')
                ->all()
        );
    }

    public function getAuthorIdsByTopicIds(array $topicIds): array
    {
        $query = ForumMessage::query()->withoutGlobalScope('access');
        $query->whereIn('topic_id', $topicIds);

        return $this->authorIds($query);
    }

    public function getAuthorIdsBySection(int $sectionId): array
    {
        $topics = ForumTopic::query()->withoutGlobalScope('access')->where('section_id', $sectionId)->select('id');
        $query = ForumMessage::query()->withoutGlobalScope('access');
        $query->whereIn('topic_id', $topics);

        return $this->authorIds($query);
    }

    public function getAuthorIdsByIds(array $ids): array
    {
        return $this->authorIds(ForumMessage::query()->withoutGlobalScope('access')->whereKey($ids));
    }

    /**
     * @param Builder<ForumMessage> $messages
     * @return list<int>
     */
    private function authorIds(Builder $messages): array
    {
        return array_map(intval(...), array_values($messages->distinct()->pluck('user_id')->all()));
    }

    public function getLatestVisibleByAuthor(int $userId, int $limit): iterable
    {
        $ids = $this->visibleQuery()
            ->where('user_id', $userId)
            ->whereHas('topic.section')
            ->groupBy('topic_id')
            ->selectRaw('MAX(id) AS latest_id')
            ->orderByDesc('latest_id')
            ->limit($limit)
            ->pluck('latest_id')
            ->all();

        $posts = ForumMessage::query()->withoutGlobalScope('access');
        $posts->with('topic')->whereKey($ids)->orderByDesc('id');

        return $posts->get();
    }

    /**
     * The posts a guest may read, whoever is looking.
     *
     * @return Builder<ForumMessage>
     */
    private function visibleQuery(): Builder
    {
        $notDeleted = static fn (Builder $query) => $query->whereNull('deleted')->orWhere('deleted', '!=', 1);

        return ForumMessage::query()
            ->withoutGlobalScope('access')
            ->where($notDeleted)
            ->whereHas('topic', static fn (Builder $topic) => $topic->withoutGlobalScope('access')->where($notDeleted));
    }

    public function countAllByTopicId(int $topicId, array $filterUserIds = []): int
    {
        $query = ForumMessage::query()->where('topic_id', $topicId);

        if ($filterUserIds !== []) {
            $query->whereIn('user_id', $filterUserIds);
        }

        return $query->count();
    }

    /**
     * @return Collection<int, ForumMessage>
     */
    public function getByTopicIdWithUsersAndFiles(
        int $topicId,
        bool $upfp,
        int $limit,
        int $offset,
        array $filterUserIds = [],
    ): Collection {
        $query = ForumMessage::query()
            ->users()
            ->with('files')
            ->where('topic_id', $topicId);

        if ($filterUserIds !== []) {
            $query->whereIn('user_id', $filterUserIds);
        }

        return $query
            ->orderBy('id', $upfp ? 'DESC' : 'ASC')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function countByTopicId(int $topicId, bool $includeDeleted): int
    {
        $query = ForumMessage::query()
            ->where('topic_id', $topicId);

        if (! $includeDeleted) {
            $query->where(static function ($query): void {
                $query->whereNull('deleted')
                    ->orWhere('deleted', '!=', 1);
            });
        }

        return (int) $query->count();
    }

    public function countByTopicIdWithComparison(
        int $topicId,
        int $messageId,
        bool $upfp,
        bool $includeDeleted,
        bool $strict,
    ): int {
        $query = ForumMessage::query()
            ->where('topic_id', $topicId)
            ->where('id', $upfp ? ($strict ? '>' : '>=') : ($strict ? '<' : '<='), $messageId);

        if (! $includeDeleted) {
            $query->where(static function ($query): void {
                $query->whereNull('deleted')
                    ->orWhere('deleted', '!=', 1);
            });
        }

        return (int) $query->count();
    }

    public function markDeletedById(int $messageId, string $deletedBy): void
    {
        ForumMessage::query()
            ->where('id', $messageId)
            ->update(['deleted' => 1, 'deleted_by' => $deletedBy]);
    }

    public function restoreById(int $messageId, string $restoredBy): void
    {
        ForumMessage::query()
            ->where('id', $messageId)
            ->update(['deleted' => null, 'deleted_by' => $restoredBy]);
    }

    public function deleteById(int $messageId): void
    {
        // The answers outlive the post, hidden ones included, and lose only the link to it.
        ForumMessage::query()->withoutGlobalScope('access')->where('reply_to_id', $messageId)->update(['reply_to_id' => null]);
        ForumMessage::query()
            ->where('id', $messageId)
            ->delete();
    }

    public function getVisibleIdsByTopic(int $topicId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return ForumMessage::query()
            ->where('topic_id', $topicId)
            ->whereIn('id', $ids)
            ->where(static function ($query): void {
                $query->whereNull('deleted')
                    ->orWhere('deleted', '!=', 1);
            })
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function markDeletedByIds(array $ids, string $deletedBy): void
    {
        if ($ids === []) {
            return;
        }

        ForumMessage::query()
            ->whereIn('id', $ids)
            ->update(['deleted' => 1, 'deleted_by' => $deletedBy]);
    }

    public function getTopicCuratorCandidates(int $topicId): array
    {
        $rows = ForumMessage::query()
            ->select('forum_messages.user_id', 'forum_messages.user_name')
            ->join('users', 'users.id', '=', 'forum_messages.user_id')
            ->where('forum_messages.topic_id', $topicId)
            // A curator is appointed among the members of the topic. Whoever already holds a
            // role of the staff moderates it without being appointed to anything.
            ->whereNotExists($this->grantedRoles()->toBase())
            ->groupBy('forum_messages.user_id', 'forum_messages.user_name')
            ->orderBy('forum_messages.user_name')
            ->get();

        $candidates = [];
        foreach ($rows as $row) {
            $candidates[] = [
                'user_id'   => (int) $row->user_id,
                'user_name' => (string) $row->user_name,
            ];
        }

        return $candidates;
    }

    /**
     * The roles granted to the account the outer query is looking at, still in force.
     *
     * @return Builder<UserRole>
     */
    private function grantedRoles(): Builder
    {
        $now = time();

        /** @var Builder<UserRole> $query */
        $query = UserRole::query();
        $query->whereColumn(AuthTables::USER_ROLES . '.user_id', 'users.id');
        $query->where(
            static function (Builder $builder) use ($now): void {
                $builder->whereNull(AuthTables::USER_ROLES . '.expires_at')
                    ->orWhere(AuthTables::USER_ROLES . '.expires_at', '>', $now);
            }
        );

        return $query;
    }

    public function getTopicAuthorFilterOptions(int $topicId): array
    {
        $rows = ForumMessage::query()
            ->selectRaw('forum_messages.user_id, forum_messages.user_name, COUNT(*) as count')
            ->where('forum_messages.topic_id', $topicId)
            ->groupBy('forum_messages.user_id', 'forum_messages.user_name')
            ->orderBy('forum_messages.user_name')
            ->orderBy('forum_messages.user_id')
            ->get();

        $authors = [];
        foreach ($rows as $row) {
            $authors[] = [
                'user_id'   => (int) $row->user_id,
                'user_name' => (string) $row->user_name,
                'count'     => (int) $row->count,
            ];
        }

        return $authors;
    }

    public function countPostedByDay(int $start, int $days): array
    {
        return DailyCounts::count(ForumMessage::query(), 'date', $start, $days);
    }

    public function getTextsContaining(string $words, int $afterId, int $limit): array
    {
        /** @var array<int, string> $texts */
        $texts = ForumMessage::query()
            ->withoutGlobalScope('access')
            ->toBase()
            ->where('id', '>', $afterId)
            ->where('text', 'like', '%' . addcslashes($words, '%_\\') . '%')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('text', 'id')
            ->all();

        return $texts;
    }

    public function replaceText(int $id, string $from, string $to): bool
    {
        // Past the model: rewriting an address is no edit of the post.
        return ForumMessage::query()
            ->withoutGlobalScope('access')
            ->toBase()
            ->where('id', $id)
            ->where('text', $from)
            ->update(['text' => $to]) > 0;
    }
}
