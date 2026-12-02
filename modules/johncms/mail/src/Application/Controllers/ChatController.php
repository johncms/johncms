<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\DTO\SendMessageCommand;
use Johncms\Modules\Mail\Application\Exceptions\SendMessageException;
use Johncms\Modules\Mail\Application\UseCases\GetChatUseCase;
use Johncms\Modules\Mail\Application\UseCases\SendMessageUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ChatController
{
    public function __construct(private GetChatUseCase $chat, private SendMessageUseCase $sendMessage)
    {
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
        try {
            $this->sendMessage->execute(new SendMessageCommand($id, $text), true);
        } catch (SendMessageException $exception) {
            return $this->page($request, $id, $text, $exception->getMessage());
        }

        return new RedirectResponse('/mail/chat/' . $id . '?from=-1#mail-latest', Response::HTTP_SEE_OTHER);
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
        ], $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
