<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\Exceptions\MessageNotFoundException;
use Johncms\Modules\Mail\Application\UseCases\DownloadFileUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class DownloadFileController
{
    public function __construct(
        private DownloadFileUseCase $downloadFileUseCase,
        private ChatController $chat,
    ) {
    }

    public function __invoke(int $id): RedirectResponse|StreamedResponse|ViewResponse
    {
        if (config('mail')['chat_enabled'] ?? false) {
            return $this->chat->download(id: $id, legacy: true);
        }

        try {
            $fileUrl = $this->downloadFileUseCase->execute($id);
        } catch (MessageNotFoundException) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'    => __('Mail'),
                    'type'     => 'alert-danger',
                    'message'  => __('Such file does not exist'),
                    'back_url' => '/mail/files',
                ]
            );
        }

        return new RedirectResponse($fileUrl);
    }
}
