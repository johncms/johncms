<?php

declare(strict_types=1);

use Johncms\Http\Middleware\RequireAuthMiddleware;
use Johncms\Http\Middleware\RequireConfirmationMiddleware;
use Johncms\Modules\Guestbook\Application\Controllers\ClearGuestbookController;
use Johncms\Modules\Guestbook\Application\Controllers\DeleteEntryController;
use Johncms\Modules\Guestbook\Application\Controllers\EditEntryController;
use Johncms\Modules\Guestbook\Application\Controllers\EntryLinkController;
use Johncms\Modules\Guestbook\Application\Controllers\GuestbookController;
use Johncms\Modules\Guestbook\Application\Controllers\UploadFileController;
use Johncms\Modules\Guestbook\Application\Middlewares\GuestbookCleanAccessMiddleware;
use Johncms\Modules\Guestbook\Application\Middlewares\GuestbookEditAccessMiddleware;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPaths;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPermissions;
use Johncms\Router\RouteCollection;

return static function (RouteCollection $router): void {
    $router->map(['GET', 'POST'], '/guestbook', GuestbookController::class)->name('guestbook.index');
    $router->get('/guestbook/entry/{id:number}', EntryLinkController::class)->name('guestbook.entry');
    $router
        ->map(['GET', 'POST'], '/guestbook/edit/{id:number}', EditEntryController::class)
        ->name('guestbook.edit')
        ->addMiddleware(GuestbookEditAccessMiddleware::class);
    $router
        ->post('/guestbook/delpost/{id:number}', DeleteEntryController::class)
        ->name('guestbook.delete')
        ->addMiddleware(GuestbookEditAccessMiddleware::class)
        ->addMiddleware(RequireConfirmationMiddleware::class);
    $router
        ->post('/guestbook/clean', ClearGuestbookController::class)
        ->name('guestbook.clean')
        ->addMiddleware(GuestbookCleanAccessMiddleware::class)
        ->addMiddleware(RequireConfirmationMiddleware::class);
    $router->map(['GET', 'POST'], '/guestbook/upload_file', UploadFileController::class)
        ->name('guestbook.upload_file')
        ->addMiddleware(RequireAuthMiddleware::class);

    $router->group('', static function (RouteCollection $club): void {
        $club
            ->map(['GET', 'POST'], rtrim(GuestbookPaths::ADMIN_CLUB, '/'), GuestbookController::class)
            ->name('guestbook.admin_club.index')
            ->defaults(['adminClub' => true]);
        $club
            ->map(['GET', 'POST'], GuestbookPaths::ADMIN_CLUB . 'edit/{id:number}', EditEntryController::class)
            ->name('guestbook.admin_club.edit')
            ->defaults(['adminClub' => true])
            ->addMiddleware(GuestbookEditAccessMiddleware::class);
        $club
            ->post(GuestbookPaths::ADMIN_CLUB . 'delpost/{id:number}', DeleteEntryController::class)
            ->name('guestbook.admin_club.delete')
            ->defaults(['adminClub' => true])
            ->addMiddleware(GuestbookEditAccessMiddleware::class)
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $club
            ->post(GuestbookPaths::ADMIN_CLUB . 'clean', ClearGuestbookController::class)
            ->name('guestbook.admin_club.clean')
            ->defaults(['adminClub' => true])
            ->addMiddleware(GuestbookCleanAccessMiddleware::class)
            ->addMiddleware(RequireConfirmationMiddleware::class);
    })->permission(permission: GuestbookPermissions::ADMIN_CLUB_VIEW, hidden: true);
};
