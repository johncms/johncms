<?php

declare(strict_types=1);

use Johncms\Modules\Mail\Application\Controllers\BlockUserController;
use Johncms\Modules\Mail\Application\Controllers\BlocklistIndexController;
use Johncms\Modules\Mail\Application\Controllers\ChatController;
use Johncms\Modules\Mail\Application\Controllers\FilesController;
use Johncms\Http\Middleware\RequireConfirmationMiddleware;
use Johncms\Modules\Mail\Application\Controllers\LegacyMailRedirectController;
use Johncms\Modules\Mail\Application\Controllers\UnblockUserController;
use Johncms\Modules\Mail\Application\Middlewares\AuthorizedUserMiddleware;
use Johncms\Modules\Mail\Application\Middlewares\MailAvailabilityMiddleware;
use Johncms\Router\RouteCollection;

return static function (RouteCollection $router): void {
    // All routes require an authenticated user
    $mailGroup = $router->group('', function (RouteCollection $r): void {
        $r->get('/mail', [ChatController::class, 'index'])->name('mail.index');
        $r->post('/mail/updates', [ChatController::class, 'updates'])->name('mail.updates');
        $r->get('/mail/recipients', [ChatController::class, 'recipients'])->name('mail.recipients');
        $r->get('/mail/attachment/{id:number}', [ChatController::class, 'download'])->name('mail.attachment');
        $r->get('/mail/{id:number}', [ChatController::class, 'index'])->name('mail.chat');
        $r->post('/mail/{id:number}', [ChatController::class, 'send'])->name('mail.send');
        $r->post('/mail/{id:number}/updates', [ChatController::class, 'updates'])->name('mail.chat.updates');
        $r->post('/mail/{id:number}/change', [ChatController::class, 'change'])->name('mail.chat.change');

        $r->get('/mail/blocklist', BlocklistIndexController::class)->name('mail.blocklist');
        $r->post('/mail/block/{userId:number}', BlockUserController::class)->name('mail.block')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/mail/unblock/{userId:number}', UnblockUserController::class)->name('mail.unblock')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->get('/mail/files', FilesController::class)->name('mail.files');

        // Addresses of the mailbox before conversations, still found in bookmarks and old posts.
        $r->get('/mail/incoming', [LegacyMailRedirectController::class, 'mailbox']);
        $r->get('/mail/outgoing', [LegacyMailRedirectController::class, 'mailbox']);
        $r->get('/mail/contacts', [LegacyMailRedirectController::class, 'mailbox']);
        $r->get('/mail/write/{id:number}', [LegacyMailRedirectController::class, 'conversation']);
        $r->get('/mail/load/{id:number}', [ChatController::class, 'downloadLegacy'])->name('mail.load');
    });
    $mailGroup->addMiddleware(AuthorizedUserMiddleware::class);
    $mailGroup->addMiddleware(MailAvailabilityMiddleware::class);
};
