<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Files\StoredFileStream;
use Johncms\Http\Request;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\DTO\SendMessageCommand;
use Johncms\Modules\Mail\Application\Exceptions\SendMessageException;
use Johncms\Modules\Mail\Application\UseCases\ChangeChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetChatAttachmentUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\SendMessageUseCase;
use Johncms\View\RendererInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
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
        private RendererInterface $renderer,
    ) {
    }

    public function index(Request $request, int $id = 0): ViewResponse
    {
        return $this->page($request, $id);
    }

    public function send(Request $request, int $id): ViewResponse|RedirectResponse|JsonResponse
    {
        $text = $request->body('text');
        $upload = $request->files->get('attachment');
        $file = $upload instanceof UploadedFile && $upload->getError() !== UPLOAD_ERR_NO_FILE
            ? $this->uploads->fromUploadedFile($upload)
            : null;
        try {
            $this->sendMessage->execute(new SendMessageCommand($id, $text, $file));
        } catch (SendMessageException $exception) {
            if ($request->headers->get('Accept') === 'application/json') {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->page($request, $id, $text, $exception->getMessage());
        }

        if ($request->headers->get('Accept') === 'application/json') {
            return new JsonResponse(['sent' => true]);
        }

        return new RedirectResponse('/mail/' . $id . '?from=-1#mail-latest', Response::HTTP_SEE_OTHER);
    }

    public function updates(Request $request, int $id = 0): Response
    {
        $seen = $id > 0 && $request->body('read_latest') === '1'
            ? $this->chat->latestIncoming($id)
            : filter_var($request->body('seen'), FILTER_VALIDATE_INT);
        if ($id > 0 && $seen > 0) {
            $this->chat->markSeen($id, $seen);
        }

        // What the client shows depends on the changes of the conversations and on the part of
        // them it asked for; when neither moved there is nothing to render.
        $cursor = hash('sha256', implode(':', [
            $this->chat->changesCursor(),
            $id,
            $request->queryInt('from'),
            $request->queryInt('before'),
            $request->queryInt('page', 1),
        ]));
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($cursor === $request->body('cursor')) {
            return new Response('', Response::HTTP_NO_CONTENT, $headers);
        }

        $data = $this->chatData($request, $id);
        $dialogs = $this->renderer->render('@mail/public/components/chat-dialogs.twig', $data);
        $messages = $this->renderer->render('@mail/public/components/chat-messages.twig', $data);

        return new JsonResponse([
            'cursor'   => $cursor,
            'dialogs'  => $dialogs,
            'messages' => $messages,
            'older'    => $data['older'],
            'newer'    => $data['newer'],
            'latest'   => $data['latest'],
        ], Response::HTTP_OK, $headers);
    }

    public function seen(Request $request, int $id, int $messageId): Response
    {
        $referrer = $request->headers->get('Referer', '');
        if (
            $request->headers->get('Sec-Fetch-Site') === 'same-origin'
            || str_starts_with($referrer, $request->getSchemeAndHttpHost() . '/mail/')
        ) {
            $this->chat->markSeen($id, $messageId);
        }

        return new Response('', Response::HTTP_NO_CONTENT, ['Cache-Control' => 'private, no-store']);
    }

    public function change(Request $request, int $id): RedirectResponse|ViewResponse
    {
        $messageId = filter_var($request->body('message_id'), FILTER_VALIDATE_INT) ?: 0;
        if (! $this->changeChat->execute($id, $messageId, $request->body('action'), $request->body('text'))) {
            return $this->page($request, $id, '', __('Access forbidden'));
        }

        return new RedirectResponse('/mail/' . $id, Response::HTTP_SEE_OTHER);
    }

    public function download(int $id): StreamedResponse
    {
        return $this->stream($this->attachment->execute($id));
    }

    /** A link to an attachment of the 9.x mailbox, by the id of its letter. */
    public function downloadLegacy(int $id): StreamedResponse
    {
        return $this->stream($this->attachment->fromLegacy($id));
    }

    private function stream(?StoredFileStream $file): StreamedResponse
    {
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
        $data = $this->chatData($request, $id);
        if ($id > 0 && $request->queryInt('read_latest') === 1) {
            $data['last_incoming'] = $this->chat->latestIncoming($id);
        }
        $search = mb_substr($request->queryParam('recipient'), 0, 50);

        return new ViewResponse('@mail/public/chat.twig', $data + [
            'title'      => __('Mail'),
            'text'       => $text,
            'error'      => $error,
            'file_limit' => $this->sendMessage->chatFileLimit(),
            'search'     => $search,
            'recipients' => $this->chat->findRecipients($search),
        ], $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** @return array<string, mixed> */
    private function chatData(Request $request, int $id): array
    {
        $page = max(1, min(100000, $request->queryInt('page', 1)));
        $data = $this->chat->execute($id, max(0, $request->queryInt('before')), $request->queryInt('from'), $page);
        if ($id > 0 && $data['peer'] === null) {
            pageNotFound();
        }

        return $data + ['page' => $page];
    }
}
