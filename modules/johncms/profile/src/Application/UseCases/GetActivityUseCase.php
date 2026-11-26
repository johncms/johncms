<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Illuminate\Support\Collection;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Comments\Application\CommentExcerpt;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;
use Johncms\Modules\Forum\Application\Services\ForumSectionPathService;
use Johncms\Modules\Forum\Application\Services\ForumTopicPathService;
use Johncms\Modules\Forum\Domain\Models\ForumMessage;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Guestbook\Application\Services\GuestbookEntryTextFormatter;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Modules\Guestbook\Domain\Models\GuestbookEntry;
use Johncms\Modules\Profile\Application\DTO\ActivityDTO;
use Johncms\Modules\Profile\Application\Exceptions\ProfileAccessForbiddenException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Application\Services\ForumActivityPreviewService;
use Johncms\Modules\Profile\Domain\Enums\ActivityType;
use Johncms\Modules\Profile\Domain\Repository\ProfileActivityRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\Users\User;
use Johncms\Utils\DateFormatterInterface;

final readonly class GetActivityUseCase
{
    public function __construct(
        private StaffTitles $staffTitles,
        private ProfileUserRepositoryInterface $profileUserRepository,
        private ProfileActivityRepositoryInterface $activityRepository,
        private ForumActivityPreviewService $forumPreview,
        private ForumTopicPathService $topicPathService,
        private ForumSectionPathService $sectionPathService,
        private GuestbookEntryTextFormatter $guestbookTextFormatter,
        private CommentExcerpt $excerpt,
        private DateFormatterInterface $dateFormatter,
        private AccessCheckerInterface $accessChecker,
    ) {
    }

    public function canView(ActivityType $type): bool
    {
        return $this->accessChecker->allows(match ($type) {
            ActivityType::Comments => GuestbookPermissions::VIEW,
            ActivityType::Messages, ActivityType::Topics => ForumPermissions::VIEW,
        });
    }

    public function count(int $userId, ActivityType $type): int
    {
        $profileUser = $this->loadAccessibleProfile($userId, $type);

        return match ($type) {
            ActivityType::Comments => $this->activityRepository->countGuestbookEntries(
                $profileUser->id,
                $this->includeAdminClub()
            ),
            ActivityType::Topics   => $this->activityRepository->countForumTopics($profileUser->id, $this->includeDeleted()),
            ActivityType::Messages => $this->activityRepository->countForumMessages($profileUser->id, $this->includeDeleted()),
        };
    }

    public function getPage(int $userId, ActivityType $type, int $limit, int $offset): ActivityDTO
    {
        $profileUser = $this->loadAccessibleProfile($userId, $type);

        $includeDeleted = $this->includeDeleted();

        $records = match ($type) {
            ActivityType::Comments => $this->activityRepository->getGuestbookEntries(
                $profileUser->id,
                $this->includeAdminClub(),
                $limit,
                $offset
            ),
            ActivityType::Topics   => $this->activityRepository->getForumTopics($profileUser->id, $includeDeleted, $limit, $offset),
            ActivityType::Messages => $this->activityRepository->getForumMessages($profileUser->id, $includeDeleted, $limit, $offset),
        };

        if ($type !== ActivityType::Comments && $records->isNotEmpty()) {
            $this->sectionPathService->preloadPaths();
        }

        $items = match ($type) {
            ActivityType::Comments => $this->mapComments($records),
            ActivityType::Topics   => $this->mapTopics($records, $includeDeleted),
            ActivityType::Messages => $this->mapMessages($records),
        };

        return new ActivityDTO(
            itemType: $type->itemType(),
            items: $items,
            profileName: $profileUser->name,
            profileId: $profileUser->id,
        );
    }

    /**
     * @return list<array{source: string, title: string, where: string, text: string, url: string, date: string, hidden: bool, timestamp: int}>
     */
    public function recent(User $owner, int $limit): array
    {
        $items = [];
        if ($this->canView(ActivityType::Messages)) {
            $posts = $this->activityRepository->getForumMessages(userId: $owner->id, includeDeleted: $this->includeDeleted(), limit: $limit, offset: 0, byDate: true);
            if ($posts->isNotEmpty()) {
                $this->sectionPathService->preloadPaths();
            }

            foreach ($this->mapMessages($posts) as $post) {
                $items[] = [
                    'source'    => 'forum',
                    'title'     => $post['topic_name'],
                    'where'     => $post['section_name'],
                    'text'      => mb_strimwidth($post['text'], 0, CommentExcerpt::LENGTH, '…', 'UTF-8'),
                    'url'       => $post['message_url'],
                    'date'      => $post['display_date'],
                    'hidden'    => $post['hidden'],
                    'timestamp' => $post['timestamp'],
                ];
            }
        }

        if ($this->canView(ActivityType::Comments)) {
            $entries = $this->activityRepository->getGuestbookEntries(userId: $owner->id, includeAdmin: $this->includeAdminClub(), limit: $limit, offset: 0, byDate: true);
            foreach ($entries as $entry) {
                $timestamp = (int) $entry->getRawOriginal('time');
                $items[] = [
                    'source'    => 'guestbook',
                    'title'     => __('Guestbook entry'),
                    'where'     => '',
                    'text'      => $this->excerpt->of((string) $this->guestbookTextFormatter->formatPost($entry)),
                    'url'       => '/guestbook/entry/' . $entry->id,
                    'date'      => $this->dateFormatter->format($timestamp),
                    'hidden'    => false,
                    'timestamp' => $timestamp,
                ];
            }
        }

        usort($items, static fn (array $left, array $right): int => $right['timestamp'] <=> $left['timestamp']);

        return array_slice($items, 0, $limit);
    }

    private function loadAccessibleProfile(int $userId, ActivityType $type): User
    {
        $profileUser = $this->profileUserRepository->findById($userId);

        // An account awaiting confirmation exists only for whoever is allowed to see one
        if ($profileUser === null || (! $profileUser->preg && ! $this->accessChecker->allows(CorePermissions::USERS_UNCONFIRMED_VIEW))) {
            throw new ProfileNotFoundException();
        }

        if (! $this->canView($type)) {
            throw new ProfileAccessForbiddenException();
        }

        return $profileUser;
    }

    private function includeDeleted(): bool
    {
        return $this->accessChecker->allows(ForumPermissions::DELETED_VIEW);
    }

    /**
     * Whether the entries of the admin club count as activity. The guestbook decides who may
     * enter the club, so the question is asked with its permission.
     */
    private function includeAdminClub(): bool
    {
        return $this->accessChecker->allows(GuestbookPermissions::ADMIN_CLUB_VIEW);
    }

    /**
     * @param Collection<int, ForumMessage> $records
     * @return array<int, array<string, mixed>>
     */
    private function mapMessages(Collection $records): array
    {
        $rows = [];
        foreach ($records as $message) {
            if (! $message instanceof ForumMessage) {
                continue;
            }
            $topic = $message->topic;
            $section = $topic?->section;
            $category = $section?->parentSection;

            $rows[] = [
                'topic_url'     => $topic === null ? '/forum/' : $this->topicPathService->getTopicUrl($topic),
                'topic_name'    => $topic->name ?? '',
                'topic_id'      => $message->topic_id,
                'hidden'        => (bool) $message->deleted || (bool) $topic?->deleted,
                'text'          => $this->forumPreview->make(
                    (string) $message->text,
                    $this->staffTitles->isStaff((int) $message->user_id)
                ),
                'message_url'   => '/forum/post/' . $message->id . '/',
                'timestamp'     => $message->date,
                'display_date'  => $this->dateFormatter->format($message->date),
                'category_name' => $category->name ?? '',
                'category_url'  => $category === null ? '/forum/' : $this->sectionPathService->getSectionUrl($category),
                'section_name'  => $section->name ?? '',
                'section_url'   => $section === null ? '/forum/' : $this->sectionPathService->getSectionUrl($section),
            ];
        }

        return $rows;
    }

    /**
     * @param Collection<int, ForumTopic> $records
     * @return array<int, array<string, mixed>>
     */
    private function mapTopics(Collection $records, bool $includeDeleted): array
    {
        $firstMessages = $this->activityRepository->getFirstTopicMessages(
            $records->map(static fn (ForumTopic $topic): int => $topic->id)->values()->all(),
            $includeDeleted,
        );
        $this->staffTitles->preload($firstMessages->map(static fn (ForumMessage $message): int => $message->user_id)->values()->all());

        $rows = [];
        foreach ($records as $topic) {
            if (! $topic instanceof ForumTopic) {
                continue;
            }
            $section = $topic->section;
            $category = $section?->parentSection;
            $firstMessage = $firstMessages->get($topic->id);
            $lastPostDate = $topic->last_post_date ?? $firstMessage?->date;

            $rows[] = [
                'topic_url'     => $this->topicPathService->getTopicUrl($topic),
                'topic_name'    => $topic->name,
                'topic_id'      => $topic->id,
                'hidden'        => (bool) $topic->deleted,
                'text'          => $this->forumPreview->make(
                    (string) ($firstMessage->text ?? ''),
                    $this->staffTitles->isStaff((int) ($firstMessage->user_id ?? 0))
                ),
                'display_date'  => $lastPostDate === null ? '' : $this->dateFormatter->format($lastPostDate),
                'category_name' => $category->name ?? '',
                'category_url'  => $category === null ? '/forum/' : $this->sectionPathService->getSectionUrl($category),
                'section_name'  => $section->name ?? '',
                'section_url'   => $section === null ? '/forum/' : $this->sectionPathService->getSectionUrl($section),
            ];
        }

        return $rows;
    }

    /**
     * @param Collection<int, GuestbookEntry> $records
     * @return array<int, array<string, mixed>>
     */
    private function mapComments(Collection $records): array
    {
        $rows = [];
        foreach ($records as $entry) {
            if (! $entry instanceof GuestbookEntry) {
                continue;
            }
            $rows[] = [
                'display_date' => $this->dateFormatter->format((int) $entry->getRawOriginal('time')),
                'text'         => $this->guestbookTextFormatter->formatPost($entry),
            ];
        }

        return $rows;
    }
}
