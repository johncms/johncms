<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Infrastructure\Persistence\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Forum\Domain\Enums\HiddenListTab;
use Johncms\Modules\Forum\Domain\Models\ForumFile;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumSection;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Repository\HiddenForumRepositoryInterface;
use Johncms\Modules\Forum\Domain\ValueObjects\HiddenListFilter;
use Johncms\Users\User;

/**
 * The scopes that hide deleted topics, posts and files from a reader do not apply here: hidden
 * content is what this list is about.
 */
final class HiddenForumRepository implements HiddenForumRepositoryInterface
{
    private const int BATCH = 500;

    public function count(HiddenListFilter $filter): int
    {
        return $this->query($filter)->count();
    }

    public function totals(): array
    {
        return [
            HiddenListTab::POSTS->value  => $this->query(new HiddenListFilter(HiddenListTab::POSTS))->count(),
            HiddenListTab::TOPICS->value => $this->query(new HiddenListFilter(HiddenListTab::TOPICS))->count(),
        ];
    }

    public function posts(HiddenListFilter $filter, int $limit, int $offset): Collection
    {
        return $this->postsQuery($filter)
            ->with([
                'topic' => static fn ($query) => $query->withoutGlobalScope('access'),
                'topic.section',
                'user',
            ])
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function topics(HiddenListFilter $filter, int $limit, int $offset): Collection
    {
        return $this->topicsQuery($filter)
            ->with('section')
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    public function hiders(HiddenListTab $tab): array
    {
        return $this->query(new HiddenListFilter($tab))
            ->where('deleted_by', '!=', '')
            ->distinct()
            ->orderBy('deleted_by')
            ->pluck('deleted_by')
            ->all();
    }

    public function authorName(int $userId): ?string
    {
        return User::query()->whereKey($userId)->value('name');
    }

    public function topicName(int $topicId): ?string
    {
        return ForumTopic::query()->withoutGlobalScope('access')->whereKey($topicId)->value('name');
    }

    public function sectionName(int $sectionId): ?string
    {
        return ForumSection::query()->whereKey($sectionId)->value('name');
    }

    public function attachmentFilenames(HiddenListFilter $filter): array
    {
        $filenames = [];
        foreach (array_chunk($this->query($filter)->pluck('id')->all(), self::BATCH) as $chunk) {
            $files = ForumFile::query()->withoutGlobalScope('access');
            $files->whereIn($filter->tab === HiddenListTab::POSTS ? 'post' : 'topic', $chunk);
            foreach ($files->pluck('filename')->all() as $filename) {
                $filenames[] = (string) $filename;
            }
        }

        return $filenames;
    }

    public function delete(HiddenListFilter $filter): array
    {
        $ids = array_map(intval(...), $this->query($filter)->pluck('id')->all());
        if ($ids === []) {
            return [];
        }

        // In parts: a query may name only so many ids, and years of hidden posts are more.
        if ($filter->tab === HiddenListTab::POSTS) {
            foreach (array_chunk($ids, self::BATCH) as $chunk) {
                ForumFile::query()->withoutGlobalScope('access')->whereIn('post', $chunk)->delete();
                // The answers outlive the posts and lose only the link to them.
                ForumMessage::query()->withoutGlobalScope('access')->whereIn('reply_to_id', $chunk)->update(['reply_to_id' => null]);
                ForumMessage::query()->withoutGlobalScope('access')->whereIn('id', $chunk)->delete();
            }

            return $ids;
        }

        $messageIds = [];
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            $posts = ForumMessage::query()->withoutGlobalScope('access')->whereIn('topic_id', $chunk)->pluck('id')->all();
            foreach ($posts as $id) {
                $messageIds[] = (int) $id;
            }
            ForumFile::query()->withoutGlobalScope('access')->whereIn('topic', $chunk)->delete();
            ForumMessage::query()->withoutGlobalScope('access')->whereIn('topic_id', $chunk)->delete();
            ForumTopic::query()->withoutGlobalScope('access')->whereIn('id', $chunk)->delete();
        }

        return $messageIds;
    }

    /**
     * @return Builder<ForumMessage>|Builder<ForumTopic>
     */
    private function query(HiddenListFilter $filter): Builder
    {
        return $filter->tab === HiddenListTab::POSTS ? $this->postsQuery($filter) : $this->topicsQuery($filter);
    }

    /**
     * @return Builder<ForumMessage>
     */
    private function postsQuery(HiddenListFilter $filter): Builder
    {
        return ForumMessage::query()
            ->withoutGlobalScope('access')
            ->where('deleted', 1)
            ->when($filter->author !== null, static fn (Builder $query) => $query->where('user_id', $filter->author))
            ->when($filter->topic !== null, static fn (Builder $query) => $query->where('topic_id', $filter->topic))
            ->when($filter->hiddenBy !== null, static fn (Builder $query) => $query->where('deleted_by', $filter->hiddenBy))
            ->when($filter->search !== '', function (Builder $query) use ($filter): void {
                $like = $this->like($filter->search);
                $query->where(static function (Builder $search) use ($like): void {
                    $search->where('user_name', 'like', $like)
                        ->orWhereHas('topic', static fn (Builder $topic) => $topic->withoutGlobalScope('access')->where('name', 'like', $like));
                });
            });
    }

    /**
     * @return Builder<ForumTopic>
     */
    private function topicsQuery(HiddenListFilter $filter): Builder
    {
        return ForumTopic::query()
            ->withoutGlobalScope('access')
            ->where('deleted', 1)
            ->when($filter->author !== null, static fn (Builder $query) => $query->where('user_id', $filter->author))
            ->when($filter->section !== null, static fn (Builder $query) => $query->where('section_id', $filter->section))
            ->when($filter->hiddenBy !== null, static fn (Builder $query) => $query->where('deleted_by', $filter->hiddenBy))
            ->when($filter->search !== '', function (Builder $query) use ($filter): void {
                $like = $this->like($filter->search);
                $query->where(static fn (Builder $search) => $search->where('name', 'like', $like)->orWhere('user_name', 'like', $like));
            });
    }

    private function like(string $search): string
    {
        return '%' . addcslashes($search, '%_\\') . '%';
    }
}
