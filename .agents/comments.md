# Comments of the core and who may read them

A module does not build comments of its own: it describes its object and the core keeps the
table, the forms, moderation, answers, notifications and mentions.

## The object: `CommentSubjectInterface`

`Johncms\Comments\CommentSubjectInterface`, autotagged (`johncms.comment_subject`), no registration.

* `type()` — the key stored with every comment; at most 32 characters, never renamed.
* `find(int $id)` — `CommentSubjectDTO`, or `null` when the object is gone or the **current**
  visitor may not see it.
* `hiddenIds()` — objects the current visitor may not see, left out of the latest-comments feeds.
* `commentsChanged()` — atomic `count = count + ?`, called inside the transaction.
* `discussionViewed()` — mark what the owner had unread.

Routes: `CommentRoutes::register($r, '/blog/post/{id:number}/comments', TYPE, 'blog.comments')`.
Deleting objects: `CommentsService::deleteForSubjects(TYPE, $ids)` in the same transaction.

## Somebody else's view: `CommentAudienceInterface`

`find()` answers for the current visitor. When the core has to know whether **another** member may
read a discussion — a member mentioned with `@login` is told only then — it asks the subject through
the optional `Johncms\Comments\CommentAudienceInterface::visibleTo(Identity $identity, int $id): bool`.

Rules:

* Check permissions with `AccessCheckerInterface::allowsFor($identity, ...)`, never `allows()`;
  do not read `CurrentUser` or the session (an unlocked album password is the visitor's, not theirs).
* Keep it the same rule as `find()`: whoever can open the discussion is told about it.
* A subject that does not implement it tells nobody of mentions in its comments (fail closed).
  Implement it in every new subject.
* Reference implementations: `AlbumCommentSubject` (private and password albums), `LibraryCommentSubject`
  (premoderation), `DownloadsCommentSubject`, `NewsCommentSubject`, `ProfileGuestbookCommentSubject`.

## Mentions in a module's own texts

Outside the comments (forum posts, guestbook entries) a module wires mentions itself, as
`ForumMentions` and `GuestbookMentions` do:

1. Validation: `MentionGuard::check($html)` throws `MentionLimitException`; map it to the form
   error of the text field.
2. After saving: `MentionNotifier::notify(new MentionPlace(event, entityId, title, url, thread,
   visibleTo: fn (Identity $i): bool => ...), $html, $previousHtml, $alreadyTold)`.
   Pass the text before an edit as `$previousHtml`, and the author answered in `$alreadyTold`.
   The event must be declared under the `mentions` module in `config/notifications.global.php`.
3. On delete: `MentionNotifier::withdrawn(event, $ids)`, or `withdrawnFromThread($thread)` for a
   whole thread.
