<?php

declare(strict_types=1);

use Johncms\Modules\Mail\Application\Controllers\AddContactController;
use Johncms\Modules\Mail\Application\Controllers\BlockUserController;
use Johncms\Modules\Mail\Application\Controllers\BlocklistIndexController;
use Johncms\Modules\Mail\Application\Controllers\ChatController;
use Johncms\Modules\Mail\Application\Controllers\ContactController;
use Johncms\Modules\Mail\Application\Controllers\DeleteContactController;
use Johncms\Modules\Mail\Application\Controllers\FilesController;
use Johncms\Modules\Mail\Application\Controllers\LegacyMailRedirectController;
use Johncms\Modules\Mail\Application\Controllers\UnblockUserController;
use Johncms\Modules\Mail\Application\Middlewares\AuthorizedUserMiddleware;
use Johncms\Router\RouteCollection;

return static function (RouteCollection $router): void {
    // All routes require an authenticated user
    $mailGroup = $router->group('', function (RouteCollection $r): void {
        $r->get('/mail', [ChatController::class, 'index'])->name('mail.index');
        $r->post('/mail/updates', [ChatController::class, 'updates'])->name('mail.updates');
        $r->get('/mail/attachment/{id:number}', [ChatController::class, 'download'])->name('mail.attachment');
        $r->get('/mail/{id:number}', [ChatController::class, 'index'])->name('mail.chat');
        $r->post('/mail/{id:number}', [ChatController::class, 'send'])->name('mail.send');
        $r->post('/mail/{id:number}/updates', [ChatController::class, 'updates'])->name('mail.chat.updates');
        $r->get('/mail/{id:number}/seen/{messageId:number}', [ChatController::class, 'seen'])->name('mail.chat.seen');
        $r->post('/mail/{id:number}/change', [ChatController::class, 'change'])->name('mail.chat.change');

        $r->get('/mail/contacts', ContactController::class)->name('mail.contacts');
        $r->get('/mail/add/{id:number}', [AddContactController::class, 'confirm'])->name('mail.add.confirm');
        $r->post('/mail/add/{id:number}', [AddContactController::class, 'add'])->name('mail.add');
        $r->get('/mail/delete-contact/{id:number}', [DeleteContactController::class, 'confirm'])->name('mail.delete-contact.confirm');
        $r->post('/mail/delete-contact/{id:number}', [DeleteContactController::class, 'delete'])->name('mail.delete-contact');
        $r->get('/mail/blocklist', BlocklistIndexController::class)->name('mail.blocklist');
        $r->map(['GET', 'POST'], '/mail/block/{userId:number}', BlockUserController::class)->name('mail.block');
        $r->map(['GET', 'POST'], '/mail/unblock/{userId:number}', UnblockUserController::class)->name('mail.unblock');
        $r->get('/mail/files', FilesController::class)->name('mail.files');

        // Addresses of the mailbox before conversations, still found in bookmarks and old posts.
        $r->get('/mail/incoming', [LegacyMailRedirectController::class, 'mailbox']);
        $r->get('/mail/outgoing', [LegacyMailRedirectController::class, 'mailbox']);
        $r->get('/mail/write/{id:number}', [LegacyMailRedirectController::class, 'conversation']);
        $r->get('/mail/load/{id:number}', [ChatController::class, 'downloadLegacy'])->name('mail.load');
    });
    $mailGroup->addMiddleware(AuthorizedUserMiddleware::class);
};
