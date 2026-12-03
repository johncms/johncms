<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Database\TransactionManagerInterface;
use Johncms\Files\FileStore;
use Johncms\Files\FileStoreException;
use Johncms\Http\UploadedFileDTO;
use Johncms\Modules\Mail\Application\DTO\SendMessageCommand;
use Johncms\Modules\Mail\Application\Exceptions\SendMessageException;
use Johncms\Modules\Mail\Application\Services\AttachmentRules;
use Johncms\Modules\Mail\Domain\MessagePolicy;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Security\AntifloodCheckerInterface;
use Johncms\Users\Repository\UserRepositoryInterface;
use Johncms\Users\User;
use Throwable;

final readonly class SendMessageUseCase
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private BlocklistRepositoryInterface $blocklist,
        private AttachmentRules $attachments,
        private AntifloodCheckerInterface $antifloodChecker,
        private CurrentUser $currentUser,
        private DialogRepositoryInterface $dialogRepository,
        private FileStore $files,
        private TransactionManagerInterface $transactions,
        private UserRepositoryInterface $users,
    ) {
    }

    public function execute(SendMessageCommand $command): void
    {
        $me = $this->currentUser->id();
        $recipientId = $command->recipientId;

        if (! empty($this->currentUser->user()->ban['1']) || ! empty($this->currentUser->user()->ban['3'])) {
            throw new SendMessageException(__('Access forbidden'));
        }

        $recipient = $this->users->find($recipientId);
        if ($recipient === null) {
            throw new SendMessageException(__('User does not exists'));
        }

        $text = trim($command->text);
        if ($text === '') {
            throw new SendMessageException(__('Message cannot be empty'));
        }

        if (mb_strlen($text) > MessagePolicy::MAX_LENGTH) {
            throw new SendMessageException(sprintf(__('The message is too long: at most %d characters.'), MessagePolicy::MAX_LENGTH));
        }

        if ($recipientId === $me) {
            throw new SendMessageException(__('You cannot send messages to yourself'));
        }

        $flood = $this->antifloodChecker->getRemainingSeconds();
        if ($flood) {
            throw new SendMessageException(
                sprintf(__('You cannot add the message so often. Please, wait %d sec.'), $flood)
            );
        }

        $this->ensureRecipientAllowsMessages($recipient);

        if ($this->blocklist->isBlocked($me, $recipientId)) {
            throw new SendMessageException(__('The user at your ignore list. Sending the message is impossible.'));
        }
        if ($this->blocklist->isBlocked($recipientId, $me)) {
            throw new SendMessageException(__('The user added you in the ignore list. Sending the message isn\'t possible.'));
        }

        $this->store($me, $recipientId, $text, $command->file);
    }

    /** The largest attachment, in bytes; 0 when attachments are off. */
    public function attachmentLimit(): int
    {
        return $this->attachments->limit();
    }

    private function store(int $authorId, int $recipientId, string $text, ?UploadedFileDTO $upload): void
    {
        $file = null;
        if ($upload !== null) {
            if (! $upload->isValid() || ! is_file($upload->tmpPath)) {
                throw new SendMessageException(__('Error uploading file'));
            }
            $size = filesize($upload->tmpPath);
            if ($size === false || $this->attachmentLimit() === 0 || $size > $this->attachmentLimit()) {
                throw new SendMessageException(__('The size of the file exceeds the maximum allowable upload'));
            }
            $name = $this->validateFile($upload);
            try {
                $file = $this->files->storeLocalFile($upload->tmpPath, 'attachments', $name, 'mail');
            } catch (FileStoreException $exception) {
                throw new SendMessageException(__('Error uploading file'), 0, $exception);
            }
        }

        try {
            $this->transactions->run(function () use ($authorId, $recipientId, $text, $file): void {
                $now = time();
                $this->dialogRepository->append($authorId, $recipientId, $text, $now, $file?->id);
                $this->currentUser->user()->update(['lastpost' => $now]);
            });
        } catch (Throwable $exception) {
            if ($file !== null) {
                $this->files->delete($file->id);
            }

            throw $exception;
        }
    }

    private function ensureRecipientAllowsMessages(User $recipient): void
    {
        if ($this->accessChecker->allows(CorePermissions::SMILIES_ADMIN_USE)) {
            return;
        }

        // 9.x also had 2, "only friends", with no way to name a friend: it closes the mail as 1 does.
        $setMail = is_array($recipient->set_mail) ? $recipient->set_mail : [];
        if ((int) ($setMail['access'] ?? 0) === 0) {
            return;
        }

        if ($this->dialogRepository->findDialogId($recipient->id, $this->currentUser->id()) === null) {
            throw new SendMessageException(__('This user only accepts messages from people they already have a conversation with.'));
        }
    }

    /** Returns the name the file is kept under. */
    private function validateFile(UploadedFileDTO $file): string
    {
        $name = $this->attachments->cleanName((string) $file->clientName);
        $extension = $this->attachments->extensionOf($name);
        if ($name === '' || $name === '.' . $extension) {
            throw new SendMessageException(__('It is forbidden to upload files without a name'));
        }

        if ($extension === '') {
            throw new SendMessageException(__('It is forbidden to upload files without extension'));
        }

        if (! $this->attachments->allows($extension)) {
            throw new SendMessageException(
                sprintf(__('Files of this type cannot be attached. Allowed: %s.'), implode(', ', $this->attachments->extensions()))
            );
        }

        return $name;
    }
}
