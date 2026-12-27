<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Files\StoredFileStream;
use Johncms\Http\Request;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\DTO\ChatPageDTO;
use Johncms\Modules\Mail\Application\DTO\ChatQuery;
use Johncms\Modules\Mail\Application\DTO\SendMessageCommand;
use Johncms\Modules\Mail\Application\Exceptions\ChangeMessageException;
use Johncms\Modules\Mail\Application\Exceptions\SendMessageException;
use Johncms\Modules\Mail\Application\UseCases\ChangeChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetChatAttachmentUseCase;
use Johncms\Modules\Mail\Application\UseCases\GetChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\SendMessageUseCase;
use Johncms\Modules\Mail\Domain\MessageAction;
use Johncms\Http\Session;
use Johncms\Modules\ModuleRegistry;
use Johncms\NavChain;
use Johncms\View\RendererInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ChatController
{
    private const int SEARCH_LENGTH = 50;

    public function __construct(
        private GetChatUseCase $chat,
        private SendMessageUseCase $sendMessage,
        private GetChatAttachmentUseCase $attachment,
        private UploadedFileMapper $uploads,
        private ChangeChatUseCase $changeChat,
        private RendererInterface $renderer,
        private NavChain $navChain,
        private Session $session,
        private ModuleRegistry $modules,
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

            return $this->page($request, $id, text: $text, error: $exception->getMessage());
        }

        if ($request->headers->get('Accept') === 'application/json') {
            return new JsonResponse(['sent' => true]);
        }

        return new RedirectResponse('/mail/' . $id . '?from=-1#mail-latest', Response::HTTP_SEE_OTHER);
    }

    public function updates(Request $request, int $id = 0): Response
    {
        // The script polls on its own while the chat is open: a poll the reader did nothing in
        // keeps nobody online.
        if ($request->body('idle') === '1') {
            $request->markPassive();
        }

        if ($id > 0 && $request->body('read_latest') === '1') {
            $this->chat->markAllSeen($id);
        } elseif ($id > 0 && ($seen = filter_var($request->body('seen'), FILTER_VALIDATE_INT)) > 0) {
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
            $request->queryInt('limit'),
            $request->queryInt('unread'),
        ]));
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($cursor === $request->body('cursor')) {
            return new Response('', Response::HTTP_NO_CONTENT, $headers);
        }

        $chat = $this->load($request, $id, markRead: false);
        $messages = [
            'chat'          => $chat,
            'unread_marker' => max(0, $request->queryInt('unread')),
        ];

        return new JsonResponse([
            'cursor'   => $cursor,
            'dialogs'  => $this->renderer->render('@mail/public/components/chat-dialogs.twig', ['chat' => $chat]),
            'messages' => $this->renderer->render('@mail/public/components/chat-messages.twig', $messages),
            'older'    => $chat->older,
            'newer'    => $chat->newer,
            'latest'   => $chat->latest,
        ], Response::HTTP_OK, $headers);
    }

    public function change(Request $request, int $id): RedirectResponse|ViewResponse|JsonResponse
    {
        $json = $request->headers->get('Accept') === 'application/json';
        $action = MessageAction::tryFrom($request->body('action'));
        $messageId = filter_var($request->body('message_id'), FILTER_VALIDATE_INT) ?: 0;
        try {
            if ($action === null) {
                throw ChangeMessageException::notFound();
            }
            $this->changeChat->execute($id, $action, $messageId, $request->body('text'));
        } catch (ChangeMessageException $exception) {
            if ($json) {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->page($request, $id, error: $exception->getMessage());
        }

        if ($json) {
            return new JsonResponse(['changed' => true]);
        }

        return new RedirectResponse('/mail/' . $id, Response::HTTP_SEE_OTHER);
    }

    /** Users found as the name of a recipient is typed, for the search of the messenger. */
    public function recipients(Request $request): Response
    {
        $search = mb_substr($request->queryParam('recipient'), 0, self::SEARCH_LENGTH);
        $html = $this->renderer->render('@mail/public/components/recipients.twig', [
            'search'     => $search,
            'recipients' => $this->chat->findRecipients($search),
        ]);

        return new Response($html, Response::HTTP_OK, ['Cache-Control' => 'private, no-store']);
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
        // Opening a conversation reads what it shows; a page answering a failed form does not.
        $chat = $this->load($request, $id, markRead: $error === null);
        $search = mb_substr($request->queryParam('recipient'), 0, self::SEARCH_LENGTH);
        $openedAtStart = $request->queryInt('from') === 0 && $request->queryInt('before') === 0;
        if ($this->modules->isEnabled('johncms/profile')) {
            $this->navChain->add(__('My Account'), '/profile/account');
        }
        $this->navChain->add(__('Messages'), '/mail');
        if ($chat->peer !== null) {
            $this->navChain->add($chat->peer->name);
        }

        return new ViewResponse('@mail/public/chat.twig', [
            'title'         => __('Messages'),
            'chat'          => $chat,
            'text'          => $text,
            'error'         => $error,
            'file_limit'    => $this->sendMessage->attachmentLimit(),
            'compose'       => $id === 0 && ($request->queryInt('new') === 1 || $search !== ''),
            'search'        => $search,
            'recipients'    => $this->chat->findRecipients($search),
            'unread_marker' => $openedAtStart ? $chat->firstUnread ?? 0 : 0,
            'message'       => $this->session->getFlash('message') ?? '',
            'message_type'  => $this->session->getFlash('message_type') ?? 'success',
        ], $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function load(Request $request, int $id, bool $markRead): ChatPageDTO
    {
        $chat = $this->chat->execute(new ChatQuery(
            peerId: $id,
            before: max(0, $request->queryInt('before')),
            from: $request->queryInt('from'),
            page: max(1, min(100000, $request->queryInt('page', 1))),
            markRead: $markRead,
            limit: $request->queryInt('limit'),
        ));

        return $chat ?? pageNotFound();
    }
}
