<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Infrastructure\Persistence\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Johncms\Modules\Forum\Domain\Repository\ForumStructureRepositoryInterface;
use Johncms\Modules\Forum\Domain\Models\ForumFile;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumSection;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Models\ForumUnread;
use Johncms\Modules\Forum\Domain\Models\ForumVote;
use Johncms\Modules\Forum\Domain\Models\ForumVoteUser;

/**
 * The structure works on every row: moving or deleting a section takes along the topics, posts
 * and files hidden from readers as well, so the scopes that hide them do not apply here.
 */
final class ForumStructureRepository implements ForumStructureRepositoryInterface
{
    public function tree(): Collection
    {
        return ForumSection::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->withCount([
                'subsections',
                // The topics a reader sees: the scope that hides deleted ones depends on who asks.
                'topics' => static fn (Builder $query): Builder => $query
                    ->withoutGlobalScope('access')
                    ->where(static function (Builder $visible): void {
                        $visible->where('deleted', '!=', 1)->orWhereNull('deleted');
                    }),
            ])
            ->get();
    }

    public function find(int $id): ?ForumSection
    {
        return ForumSection::query()->find($id);
    }

    public function nextSort(int $parentId): int
    {
        return (int) ForumSection::query()->where('parent', $parentId)->max('sort') + 1;
    }

    public function create(array $attributes): ForumSection
    {
        return ForumSection::query()->create($attributes);
    }

    public function update(ForumSection $section, array $attributes): void
    {
        $section->update($attributes);
    }

    public function moveSectionFiles(int $sectionId, int $fromParentId, int $toParentId): void
    {
        ForumFile::query()
            ->withoutGlobalScope('access')
            ->where('cat', $fromParentId)
            ->where('subcat', $sectionId)
            ->update(['cat' => $toParentId]);
    }

    public function slugExists(string $slug, int $parentId, ?int $excludeId): bool
    {
        return ForumSection::query()
            ->where('parent', $parentId)
            ->where('slug', $slug)
            ->when($excludeId !== null, fn ($query) => $query->where('id', '!=', $excludeId))
            ->exists();
    }

    public function countChildSections(int $id): int
    {
        return ForumSection::query()->where('parent', $id)->count();
    }

    public function countTopics(int $sectionId): int
    {
        return ForumTopic::query()->withoutGlobalScope('access')->where('section_id', $sectionId)->count();
    }

    public function moveSubsectionsToCategory(int $fromCategoryId, int $toCategoryId): void
    {
        $sort = (int) ForumSection::query()->where('parent', $toCategoryId)->max('sort');

        $children = ForumSection::query()->where('parent', $fromCategoryId)->get();
        foreach ($children as $child) {
            $child->parent = $toCategoryId;
            $child->sort = ++$sort;
            $child->save();
        }

        ForumFile::query()->withoutGlobalScope('access')->where('cat', $fromCategoryId)->update(['cat' => $toCategoryId]);
        $this->deleteSection($fromCategoryId);
    }

    public function moveTopicsToSection(int $fromSectionId, int $toSectionId): void
    {
        ForumTopic::query()->withoutGlobalScope('access')->where('section_id', $fromSectionId)->update(['section_id' => $toSectionId]);
        // By the topics rather than by the section the files name: these are the files that move.
        $files = ForumFile::query()->withoutGlobalScope('access');
        $files->whereIn('topic', $this->topicIds($toSectionId))->update([
            'cat'    => (int) ForumSection::query()->whereKey($toSectionId)->value('parent'),
            'subcat' => $toSectionId,
        ]);
        $this->deleteSection($fromSectionId);
    }

    public function deleteSection(int $id): void
    {
        ForumSection::query()->where('id', $id)->delete();
    }

    public function attachedFilenames(int $sectionId): array
    {
        $files = ForumFile::query()->withoutGlobalScope('access');
        $files->whereIn('topic', $this->topicIds($sectionId));

        return array_map(strval(...), array_values($files->pluck('filename')->all()));
    }

    public function deleteSectionCascade(int $id): array
    {
        $files = ForumFile::query()->withoutGlobalScope('access');
        $files->whereIn('topic', $this->topicIds($id))->delete();

        $messageIds = [];
        $topicIds = ForumTopic::query()->withoutGlobalScope('access')->where('section_id', $id)->pluck('id')->all();
        if ($topicIds !== []) {
            $messageIds = array_map(
                intval(...),
                ForumMessage::query()->withoutGlobalScope('access')->whereIn('topic_id', $topicIds)->pluck('id')->all()
            );
            ForumMessage::query()->withoutGlobalScope('access')->whereIn('topic_id', $topicIds)->delete();
            ForumVote::query()->whereIn('topic', $topicIds)->delete();
            ForumVoteUser::query()->whereIn('topic', $topicIds)->delete();
            ForumUnread::query()->whereIn('topic_id', $topicIds)->delete();
        }

        ForumTopic::query()->withoutGlobalScope('access')->where('section_id', $id)->delete();
        $this->deleteSection($id);

        return $messageIds;
    }

    /**
     * The topics of the section, hidden ones included, as a subquery.
     *
     * @return Builder<ForumTopic>
     */
    private function topicIds(int $sectionId): Builder
    {
        $topics = ForumTopic::query()->withoutGlobalScope('access');
        $topics->where('section_id', $sectionId)->select('id');

        return $topics;
    }
}
