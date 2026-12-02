<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Request;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\DTO\SendMessageCommand;
use Johncms\Modules\Mail\Application\Exceptions\SendMessageException;
use Johncms\Modules\Mail\Application\UseCases\ChangeChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetChatAttachmentUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\SendMessageUseCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ChatController
{
    public function __construct(
        private GetChatUseCase $chat,
        private SendMessageUseCase $sendMessage,
        private GetChatAttachmentUseCase $attachment,
        private UploadedFileMapper $uploads,
        private ChangeChatUseCase $changeChat,
    ) {
    }

    public function index(Request $request, int $id = 0): ViewResponse|RedirectResponse
    {
        if (! (config('mail')['chat_enabled'] ?? false)) {
            return new RedirectResponse($id > 0 ? '/mail/write/' . $id : '/mail/incoming');
        }

        return $this->page($request, $id);
    }

    public function send(Request $request, int $id): ViewResponse|RedirectResponse
    {
        if (! (config('mail')['chat_enabled'] ?? false)) {
            return new RedirectResponse('/mail/write/' . $id, Response::HTTP_SEE_OTHER);
        }

        $text = $request->body('text');
        $upload = $request->files->get('attachment');
        $file = $upload instanceof UploadedFile && $upload->getError() !== UPLOAD_ERR_NO_FILE
            ? $this->uploads->fromUploadedFile($upload)
            : null;
        try {
            $this->sendMessage->execute(new SendMessageCommand($id, $text, $file), true);
        } catch (SendMessageException $exception) {
            return $this->page($request, $id, $text, $exception->getMessage());
        }

        return new RedirectResponse('/mail/chat/' . $id . '?from=-1#mail-latest', Response::HTTP_SEE_OTHER);
    }

    public function change(Request $request, int $id): RedirectResponse|ViewResponse
    {
        if (! (config('mail')['chat_enabled'] ?? false)) {
            pageNotFound();
        }

        $messageId = filter_var($request->body('message_id'), FILTER_VALIDATE_INT) ?: 0;
        if (! $this->changeChat->execute($id, $messageId, $request->body('action'), $request->body('text'))) {
            return $this->page($request, $id, '', __('Access forbidden'));
        }

        return new RedirectResponse('/mail/chat/' . $id, Response::HTTP_SEE_OTHER);
    }

    public function download(int $id, bool $legacy = false): StreamedResponse
    {
        if (! (config('mail')['chat_enabled'] ?? false)) {
            pageNotFound();
        }

        $file = $legacy ? $this->attachment->fromLegacy($id) : $this->attachment->execute($id);
        if ($file === null) {
            pageNotFound();
        }

        return new StreamedResponse(
            static function () use ($file): void {
                try {
                    fpassthru($file->stream);
                } finally {
                    fclose($file->stream);
                }
            },
            Response::HTTP_OK,
            [
                'Content-Type'        => 'application/octet-stream',
                'Content-Length'      => (string) $file->size,
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $file->name, 'attachment'),
                'Cache-Control'       => 'private, no-store',
            ],
        );
    }

    private function page(Request $request, int $id, string $text = '', ?string $error = null): ViewResponse
    {
        $page = max(1, $request->queryInt('page', 1));
        $data = $this->chat->execute($id, max(0, $request->queryInt('before')), $request->queryInt('from'), $page);
        if ($id > 0 && $data['peer'] === null) {
            pageNotFound();
        }

        return new ViewResponse('@mail/public/chat.twig', $data + [
            'title' => __('Mail'),
            'page'  => $page,
            'text'  => $text,
            'error' => $error,
            'file_limit' => $this->sendMessage->chatFileLimit(),
        ], $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
