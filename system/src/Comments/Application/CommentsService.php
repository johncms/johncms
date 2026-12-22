<?php

declare(strict_types=1);

namespace Johncms\Comments\Application;

use DateTimeImmutable;
use DateTimeZone;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\CurrentUser;
use Johncms\Comments\Application\DTO\CommentAuthorDTO;
use Johncms\Comments\Application\DTO\CommentPageDTO;
use Johncms\Comments\Application\DTO\CommentReplyDTO;
use Johncms\Comments\Application\DTO\CommentViewDTO;
use Johncms\Comments\Application\DTO\LatestCommentDTO;
use Johncms\Comments\Application\Exceptions\CommentAccessDeniedException;
use Johncms\Comments\Application\Exceptions\CommentNotFoundException;
use Johncms\Comments\Application\Exceptions\CommentValidationException;
use Johncms\Comments\CommentEditorUploads;
use Johncms\Comments\CommentSubjectDTO;
use Johncms\Comments\CommentSubjects;
use Johncms\Comments\Domain\Comment;
use Johncms\Comments\Domain\CommentRepositoryInterface;
use Johncms\Content\ContentContext;
use Johncms\Content\ContentRendererInterface;
use Johncms\Database\TransactionManagerInterface;
use Johncms\EditorUploads\EditorUploadBindException;
use Johncms\EditorUploads\EditorUploads;
use Johncms\Mentions\Exceptions\MentionLimitException;
use Johncms\Mentions\MentionGuard;
use Johncms\Reactions\Application\DTO\ReactionBarDTO;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Security\AntifloodCheckerInterface;
use Johncms\Security\ClientInfoDTO;
use Johncms\Security\HtmlSanitizerInterface;
use Johncms\System\Utility\EditorContentNormalizer;
use Johncms\Users\ProfileLinksInterface;
use Johncms\Users\Repository\UserRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;

/**
 * The comments of the core: what a discussion shows, and every change made to it.
 *
 * A change of the comments, the counter the module keeps on its object, the number of comments of
 * the author and the pictures of the text are written in one transaction. The files of the
 * pictures go once it commits — or, for the deletions a module asks for inside its own
 * transaction, once that one does.
 */
final readonly class CommentsService
{
    /** Characters of plain text one comment may hold. */
    public const int MAX_LENGTH = 10000;

    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private CommentRepositoryInterface $comments,
        private CommentSubjects $subjects,
        private CommentAccess $access,
        private EditorUploads $uploads,
        private TransactionManagerInterface $transactions,
        private CurrentUser $currentUser,
        private UserRepositoryInterface $users,
        private StaffTitles $staff,
        private ContentRendererInterface $content,
        private HtmlSanitizerInterface $sanitizer,
        private EditorContentNormalizer $normalizer,
        private AntifloodCheckerInterface $antiflood,
        private DateFormatterInterface $dates,
        private ReplyExcerpt $excerpt,
        private MessageQuote $quote,
        private CommentReplyNotifier $replyNotifier,
        private MentionGuard $mentionGuard,
        private CommentMentions $mentions,
        private ReactionsService $reactions,
        private ProfileLinksInterface $profileLinks,
    ) {
    }

    public function count(CommentSubjectDTO $subject): int
    {
        return $this->comments->count($subject->type, $subject->id);
    }

    /**
     * How many comments each of the objects has, for a list of them that shows the numbers.
     *
     * @param list<int> $subjectIds
     * @return array<int, int> By the id of the object; an object without comments is missing.
     */
    public function countForSubjects(string $subjectType, array $subjectIds): array
    {
        return $subjectIds === [] ? [] : $this->comments->countBySubjects($subjectType, $subjectIds);
    }

    public function page(CommentSubjectDTO $subject, int $limit, int $offset): CommentPageDTO
    {
        $rows = $this->comments->getPage($subject->type, $subject->id, $limit, $offset);
        $authorCounts = $this->access->canModerate($subject)
            ? $this->comments->countByAuthors($subject->type, $subject->id, $this->authorIds($rows))
            : [];

        $bars = $this->reactions->bars(
            CommentReactionSubject::TYPE,
            array_fill_keys(array_map(static fn(Comment $row): int => $row->id, $rows), $subject->open),
            $subject->bans,
        );

        $comments = [];
        foreach ($this->views($rows) as $index => $view) {
            $comments[] = $view($subject, $authorCounts, $bars[$rows[$index]->id] ?? null);
        }

        $refusal = $this->access->writeRefusal($subject);

        return new CommentPageDTO(comments: $comments, canWrite: $refusal === null, refusal: $refusal ?? '');
    }

    /** The current visitor opened the discussion; the module marks what was unread as read. */
    public function viewed(CommentSubjectDTO $subject): void
    {
        $this->subjects->get($subject->type)?->discussionViewed($subject);
    }

    /**
     * The newest comments on every object of the kind the visitor may see, for a feed or a
     * review of the moderator. An object hidden from the visitor leaves its comments out.
     *
     * @return list<LatestCommentDTO>
     */
    public function latest(string $subjectType, int $limit, int $offset): array
    {
        $kind = $this->subjects->get($subjectType);
        $hidden = $kind?->hiddenIds();
        if ($hidden === null) {
            return [];
        }

        $rows = $this->comments->getLatest($subjectType, $hidden, $limit, $offset);
        $subjects = [];
        $latest = [];
        foreach ($this->views($rows) as $index => $view) {
            $row = $rows[$index];
            // What the query cannot know — a file gone from the disk — is still left out here.
            $subject = $subjects[$row->subject_id] ??= $kind->find($row->subject_id);
            if ($subject === null) {
                continue;
            }
            $latest[] = new LatestCommentDTO(
                subject: $subject,
                comment: $view($subject, []),
                authorId: $row->user_id,
                html: $row->text,
                writtenAt: $this->timestamp($row->created_at),
            );
        }

        return $latest;
    }

    /** What latest() pages through: the comments of the objects the visitor may see. */
    public function countOfType(string $subjectType): int
    {
        $hidden = $this->subjects->get($subjectType)?->hiddenIds();

        return $hidden === null ? 0 : $this->comments->countOfType($subjectType, $hidden);
    }

    /**
     * What a comment shows, for each row: a function of the subject it is shown under and of how
     * many comments each author left there.
     *
     * @param list<Comment> $rows
     * @return list<callable(CommentSubjectDTO, array<int, int>, ReactionBarDTO|null=): CommentViewDTO>
     */
    private function views(array $rows): array
    {
        $answered = $this->comments->getByIds(array_values(array_unique(array_filter(
            array_map(static fn(Comment $row): ?int => $row->reply_to_id, $rows)
        ))));
        $users = $this->users->findMany($this->authorIds([...$rows, ...array_values($answered)]));
        $this->staff->preload($this->authorIds($rows));
        // The template links the authors.
        $this->profileLinks->preload($this->authorIds($rows));
        $canSeeOrigin = $this->access->canSeeOrigin();

        $views = [];
        foreach ($rows as $row) {
            $user = $users[$row->user_id] ?? null;
            $parent = $row->reply_to_id === null ? null : ($answered[$row->reply_to_id] ?? null);
            $views[] = fn(CommentSubjectDTO $subject, array $authorCounts, ?ReactionBarDTO $reactions = null): CommentViewDTO => new CommentViewDTO(
                id: $row->id,
                text: $this->content->render($row->text, new ContentContext(adminSmilies: $row->staff_smilies)),
                createdAt: $this->dates->format($this->timestamp($row->created_at)),
                createdAtIso: gmdate(DATE_ATOM, $this->timestamp($row->created_at)),
                author: $user === null ? null : new CommentAuthorDTO(
                    id: $user->id,
                    name: $user->name,
                    online: $user->is_online,
                    rightsName: $this->staff->titleFor($user->id),
                ),
                authorName: $row->author_name,
                editedAt: $row->edited_at === null ? '' : $this->dates->format($this->timestamp($row->edited_at)),
                editorName: $row->editor_name ?? '',
                editCount: $row->edit_count,
                canEdit: $this->access->canEdit($subject, $row),
                canDelete: $this->access->canDelete($subject, $row),
                authorCommentCount: $authorCounts[$row->user_id] ?? 1,
                origin: $canSeeOrigin ? [
                    'ip'           => $row->author_ip ?? '',
                    'ip_via_proxy' => $row->author_ip_via_proxy ?? '',
                    'user_agent'   => $row->author_user_agent ?? '',
                ] : null,
                replyTo: $parent === null ? null : $this->recalled($subject, $parent, $users[$parent->user_id]->name ?? null, $row->text),
                reactions: $reactions,
            );
        }

        return $views;
    }

    /**
     * @param list<Comment> $rows
     * @return list<int>
     */
    private function authorIds(array $rows): array
    {
        return array_values(array_unique(array_filter(array_map(static fn(Comment $row): int => $row->user_id, $rows))));
    }

    /**
     * The comment a text being written answers, as the form recalls it: null when the subject has
     * no such comment.
     */
    public function answered(CommentSubjectDTO $subject, int $commentId): ?CommentReplyDTO
    {
        $comment = $commentId > 0 ? $this->comments->find($subject->type, $subject->id, $commentId) : null;
        if ($comment === null) {
            return null;
        }

        $author = $comment->user_id > 0 ? ($this->users->findMany([$comment->user_id])[$comment->user_id] ?? null) : null;

        return $this->recalled($subject, $comment, $author?->name);
    }

    /**
     * A comment as an answer recalls it; the name of the account wins over the one it was written
     * under. Null when the text of the answer quotes it: the quote names its author and leads to it.
     */
    private function recalled(CommentSubjectDTO $subject, Comment $comment, ?string $accountName, string $text = ''): ?CommentReplyDTO
    {
        $url = $subject->discussionUrl . '/comment/' . $comment->id;
        $quoted = $this->quote->kindIn($text, $url);
        if ($quoted === QuoteKind::Linked) {
            return null;
        }

        return new CommentReplyDTO(
            id: $comment->id,
            authorName: $accountName ?? $comment->author_name,
            excerpt: $quoted === QuoteKind::None ? $this->excerpt->of($comment->text, $comment->staff_smilies) : null,
            url: $url,
        );
    }

    /**
     * @throws CommentNotFoundException
     */
    public function find(CommentSubjectDTO $subject, int $commentId): Comment
    {
        return $this->comments->find($subject->type, $subject->id, $commentId) ?? throw new CommentNotFoundException();
    }

    /**
     * The page of the discussion the comment is on.
     *
     * @throws CommentNotFoundException
     */
    public function pageOf(CommentSubjectDTO $subject, int $commentId, int $perPage): int
    {
        return intdiv($this->comments->countBefore($this->find($subject, $commentId)), max(1, $perPage)) + 1;
    }

    /**
     * The comment it answers, when there is one, has to be of the same subject. One deleted while
     * the answer was being written leaves the answer without the link rather than refusing it.
     *
     * @throws CommentAccessDeniedException
     * @throws CommentValidationException
     */
    public function add(CommentSubjectDTO $subject, string $text, ClientInfoDTO $client, int $replyTo = 0): int
    {
        $this->access->ensureCanWrite($subject);
        $html = $this->prepare($subject, $text);

        $flood = $this->antiflood->getRemainingSeconds();
        if ($flood > 0) {
            throw new CommentValidationException(
                sprintf(d__('system', 'You cannot write so often. Wait %d seconds.'), $flood)
            );
        }

        $user = $this->currentUser->user();
        $latest = $this->comments->findLatestOfUser($subject->type, $user->id);
        if ($latest !== null && mb_strtolower($latest->text) === mb_strtolower($html)) {
            throw new CommentValidationException(d__('system', 'Message already exists'));
        }

        return $this->transactions->run(function () use ($subject, $html, $client, $user, $replyTo): int {
            // Locked till the answer is written: the comment cannot go between the two.
            $answeredAuthor = $replyTo > 0 ? ($this->comments->getLocked($subject->type, $subject->id, [$replyTo])[$replyTo] ?? null) : null;
            $comment = $this->comments->create([
                'subject_type'        => $subject->type,
                'subject_id'          => $subject->id,
                'user_id'             => $user->id,
                'text'                => $html,
                'author_name'         => $user->name,
                'author_ip'           => $client->ip,
                'author_ip_via_proxy' => $client->ipViaProxy === '' ? null : $client->ipViaProxy,
                'author_user_agent'   => $client->userAgent,
                'staff_smilies'       => $this->staff->isStaff($user->id),
                'created_at'          => gmdate(self::DATE_FORMAT),
                'reply_to_id'         => $answeredAuthor === null ? null : $replyTo,
            ]);
            $this->bindPictures($comment->id, $user->id, $html);
            if ($answeredAuthor !== null) {
                $this->replyNotifier->replied($subject, $answeredAuthor, $comment->id, $html, $user);
            }
            // The author answered was told already, by the answer itself.
            $this->mentions->written($subject, $comment->id, $html, alreadyTold: $answeredAuthor !== null ? [$answeredAuthor] : []);
            $this->subjects->get($subject->type)?->commentsChanged($subject->id, 1);
            $this->comments->changeUserCommentCount($user->id, 1);
            $this->comments->touchLastPost($user->id, time());

            return $comment->id;
        });
    }

    /**
     * @throws CommentNotFoundException
     * @throws CommentAccessDeniedException
     * @throws CommentValidationException
     */
    public function edit(CommentSubjectDTO $subject, int $commentId, string $text): void
    {
        $comment = $this->find($subject, $commentId);
        $this->access->ensureCanEdit($subject, $comment);
        $html = $this->prepare($subject, $text);
        $editor = $this->currentUser->user();

        $this->transactions->run(function () use ($subject, $comment, $html, $editor): void {
            // Read again under a lock: a comment deleted meanwhile takes no text and no picture.
            if ($this->comments->getLocked($comment->subject_type, $comment->subject_id, [$comment->id]) === []) {
                throw new CommentNotFoundException();
            }
            $this->comments->update($comment, [
                'text'        => $html,
                'edited_at'   => gmdate(self::DATE_FORMAT),
                'edited_by'   => $editor->id,
                'editor_name' => $editor->name,
                'edit_count'  => $comment->edit_count + 1,
            ]);
            $this->bindPictures($comment->id, $editor->id, $html);
            $this->mentions->written($subject, $comment->id, $html, previousHtml: $comment->text);
        });
    }

    /**
     * @throws CommentNotFoundException
     * @throws CommentAccessDeniedException
     */
    public function delete(CommentSubjectDTO $subject, int $commentId): void
    {
        $comment = $this->find($subject, $commentId);
        $this->access->ensureCanDelete($subject, $comment);

        $this->transactions->run(function () use ($subject, $comment): void {
            // Read again under a lock: a request deleting the same comment at the same moment
            // finds it gone and changes no counter a second time.
            $removed = $this->comments->getLocked($subject->type, $subject->id, [$comment->id]);
            if ($removed === []) {
                return;
            }
            $this->remove($removed);
            $this->subjects->get($subject->type)?->commentsChanged($subject->id, -count($removed));
        });
    }

    /**
     * Every comment the author of this one left under the subject.
     *
     * @return int How many were deleted.
     * @throws CommentNotFoundException
     * @throws CommentAccessDeniedException
     */
    public function deleteAuthor(CommentSubjectDTO $subject, int $commentId): int
    {
        $comment = $this->find($subject, $commentId);
        $this->access->ensureCanModerate($subject);

        return $this->transactions->run(function () use ($subject, $comment): int {
            $removed = $this->comments->getOfAuthor($subject->type, $subject->id, $comment->user_id);
            $this->remove($removed);
            $this->subjects->get($subject->type)?->commentsChanged($subject->id, -count($removed));

            return count($removed);
        });
    }

    /**
     * The objects are being deleted by their module: their comments go with them. Meant to run
     * inside the transaction of that deletion; the counters of the objects are left alone.
     *
     * @param list<int> $subjectIds
     * @return int How many comments were deleted.
     */
    public function deleteForSubjects(string $subjectType, array $subjectIds): int
    {
        return $this->transactions->run(function () use ($subjectType, $subjectIds): int {
            $removed = $this->comments->getOfSubjects($subjectType, $subjectIds);
            $this->remove($removed);

            return count($removed);
        });
    }

    /**
     * The comments of an account go: the objects count them no more, and their pictures are
     * deleted with them.
     */
    public function deleteForUser(int $userId): void
    {
        $this->transactions->run(function () use ($userId): void {
            $rows = $this->comments->getOfUser($userId);
            $perSubject = [];
            foreach ($rows as $row) {
                $key = $row['subject_type'] . ':' . $row['subject_id'];
                $perSubject[$key] ??= ['type' => $row['subject_type'], 'id' => $row['subject_id'], 'count' => 0];
                $perSubject[$key]['count']++;
            }

            $ids = array_column($rows, 'id');
            $this->comments->unlinkAnswers($ids);
            $this->comments->delete($ids);
            $this->uploads->detach(CommentEditorUploads::OWNER_TYPE, $ids);
            $this->replyNotifier->withdrawn($ids);
            $this->mentions->withdrawn($ids);
            $this->reactions->deleteForSubjects(CommentReactionSubject::TYPE, $ids);
            foreach ($perSubject as $subject) {
                // The module of a kind may be switched off: its objects are not counted then.
                $this->subjects->get($subject['type'])?->commentsChanged($subject['id'], -$subject['count']);
            }
        });
    }

    /** How many comments of the user stand under objects the current visitor may see. */
    public function countVisibleOf(int $userId): int
    {
        $count = 0;
        foreach ($this->subjects->all() as $type => $kind) {
            $hidden = $kind->hiddenIds();
            if ($hidden !== null) {
                $count += $this->comments->countOfType($type, $hidden, $userId);
            }
        }

        return $count;
    }

    public function countForUser(int $userId): int
    {
        return $this->comments->countOfUser($userId);
    }

    /**
     * The text as it is stored: the empty edges the editor leaves trimmed, the HTML cleaned.
     *
     * @throws CommentValidationException
     */
    private function prepare(CommentSubjectDTO $subject, string $text): string
    {
        $html = $this->sanitizer->sanitize($this->normalizer->trimEdgeEmptyBlocks(trim($text)));

        // A picture or a video alone is a comment; only a text that shows nothing is empty.
        if ($html === '' || $this->content->renderOrNull($html) === null) {
            throw new CommentValidationException($subject->wording->emptyText);
        }
        if (mb_strlen($this->sanitizer->toPlainText($html)) > self::MAX_LENGTH) {
            throw new CommentValidationException(
                sprintf(d__('system', 'The comment is too long: at most %d characters.'), self::MAX_LENGTH)
            );
        }

        try {
            $this->mentionGuard->check($html);
        } catch (MentionLimitException $exception) {
            throw new CommentValidationException($exception->getMessage(), 0, $exception);
        }

        return $html;
    }

    /**
     * @throws CommentValidationException
     */
    private function bindPictures(int $commentId, int $userId, string $html): void
    {
        try {
            $this->uploads->bind(CommentEditorUploads::OWNER_TYPE, $commentId, $userId, $html);
        } catch (EditorUploadBindException $exception) {
            throw new CommentValidationException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Delete the comments, their pictures, the notifications of their answers, and what their
     * authors are counted.
     *
     * @param array<int, int> $authorsById
     */
    private function remove(array $authorsById): void
    {
        if ($authorsById === []) {
            return;
        }

        $ids = array_keys($authorsById);
        $this->comments->unlinkAnswers($ids);
        $this->comments->delete($ids);
        $this->uploads->detach(CommentEditorUploads::OWNER_TYPE, $ids);
        $this->replyNotifier->withdrawn($ids);
        $this->mentions->withdrawn($ids);
        $this->reactions->deleteForSubjects(CommentReactionSubject::TYPE, $ids);
        foreach (array_count_values($authorsById) as $userId => $count) {
            $this->comments->changeUserCommentCount($userId, -$count);
        }
    }

    private function timestamp(string $utc): int
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->getTimestamp();
    }
}
