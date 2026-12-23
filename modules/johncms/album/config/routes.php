<?php

declare(strict_types=1);

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Http\Middleware\RequireConfirmationMiddleware;
use Johncms\Modules\Album\Application\Controllers\Admin\AlbumSettingsController;
use Johncms\Modules\Album\Application\Controllers\AlbumIndexController;
use Johncms\Modules\Album\Application\Controllers\DeleteAlbumController;
use Johncms\Modules\Album\Application\Controllers\DeletePhotoController;
use Johncms\Modules\Album\Application\Controllers\EditAlbumController;
use Johncms\Modules\Album\Application\Controllers\EditPhotoController;
use Johncms\Modules\Album\Application\Controllers\MovePhotoController;
use Johncms\Modules\Album\Application\Controllers\PhotoImageController;
use Johncms\Modules\Album\Application\Controllers\PhotoProfileController;
use Johncms\Modules\Album\Application\Controllers\ShowAlbumController;
use Johncms\Modules\Album\Application\Controllers\ShowPhotoController;
use Johncms\Modules\Album\Application\Controllers\SortAlbumController;
use Johncms\Modules\Album\Application\Controllers\UploadPhotoController;
use Johncms\Modules\Album\Application\Controllers\TopController;
use Johncms\Modules\Album\Application\Controllers\UserAlbumsController;
use Johncms\Modules\Album\Application\Controllers\UsersListController;
use Johncms\Modules\Album\Application\Controllers\VotePhotoController;
use Johncms\Modules\Album\Application\Middlewares\AuthorizedUserMiddleware;
use Johncms\Modules\Album\Application\Middlewares\AlbumCommentReadMiddleware;
use Johncms\Router\RouteCollection;
use Johncms\Comments\CommentRoutes;
use Johncms\Modules\Album\Application\Comments\AlbumCommentSubject;

return static function (RouteCollection $router): void {
    // The whole module requires an authenticated user. Routes are kept in
    // registration order so the static segments (users, top, user/...) match
    // before the catch-all numeric routes (/album/{al}, /album/photo/{img}).
    $albumGroup = $router->group('', function (RouteCollection $r): void {
        $r->get('/album', AlbumIndexController::class)->name('album.index');

        $r->get('/album/users', UsersListController::class)->name('album.users');
        $r->get('/album/users/{filter}', UsersListController::class)
            ->name('album.users.filter')
            ->requirements(['filter' => 'boys|girls']);

        $r->get('/album/top', TopController::class)->name('album.top');
        $r->get('/album/top/{filter}', TopController::class)
            ->name('album.top.filter')
            ->requirements(['filter' => 'recent-comments|views|downloads|comments|votes|worst|my-comments']);

        // Create a new album for the given user (GET form + POST save).
        $r->get('/album/user/{id:number}/create', [EditAlbumController::class, 'createForm'])->name('album.album.create');
        $r->post('/album/user/{id:number}/create', [EditAlbumController::class, 'createSave'])->name('album.album.create.save');

        $r->get('/album/user/{id:number}', UserAlbumsController::class)->name('album.user');

        // Edit an existing album (GET form + POST save).
        $r->get('/album/{al:number}/edit', [EditAlbumController::class, 'editForm'])->name('album.album.edit');
        $r->post('/album/{al:number}/edit', [EditAlbumController::class, 'editSave'])->name('album.album.edit.save');

        $r->post('/album/{al:number}/delete', [DeleteAlbumController::class, 'delete'])
            ->name('album.album.delete.submit')
            ->addMiddleware(RequireConfirmationMiddleware::class);

        // Reorder an album within the owner's sort order (POST only).
        $r->post('/album/{al:number}/move-up', [SortAlbumController::class, 'moveUp'])->name('album.album.move-up');
        $r->post('/album/{al:number}/move-down', [SortAlbumController::class, 'moveDown'])->name('album.album.move-down');

        // Upload a photo into an album (GET form + POST submit).
        $r->get('/album/{al:number}/upload', [UploadPhotoController::class, 'form'])->name('album.album.upload');
        $r->post('/album/{al:number}/upload', [UploadPhotoController::class, 'upload'])->name('album.album.upload.submit');

        // Edit a photo's description (GET form + POST save).
        $r->get('/album/photo/{img:number}/edit', [EditPhotoController::class, 'form'])->name('album.photo.edit');
        $r->post('/album/photo/{img:number}/edit', [EditPhotoController::class, 'save'])->name('album.photo.edit.save');

        // Move a photo to another album (GET form + POST submit).
        $r->get('/album/photo/{img:number}/move', [MovePhotoController::class, 'form'])->name('album.photo.move');
        $r->post('/album/photo/{img:number}/move', [MovePhotoController::class, 'move'])->name('album.photo.move.submit');

        $r->post('/album/photo/{img:number}/delete', [DeletePhotoController::class, 'delete'])
            ->name('album.photo.delete.submit')
            ->addMiddleware(RequireConfirmationMiddleware::class);

        // Vote for a photo (POST only); redirects back to the photo page.
        $r->post('/album/photo/{img:number}/vote/{type}', VotePhotoController::class)
            ->name('album.photo.vote')
            ->requirements(['type' => 'plus|minus']);

        $r->get('/album/photo/{img:number}/image/{variant}', PhotoImageController::class)
            ->name('album.photo.image')
            ->mediaRequest();
        $r->get('/album/photo/{img:number}/download', [PhotoImageController::class, 'download'])
            ->name('album.photo.download');

        $r->post('/album/photo/{img:number}/profile', PhotoProfileController::class)
            ->name('album.photo.profile')
            ->addMiddleware(RequireConfirmationMiddleware::class);

        // The discussion of a photo: the comments of the core, under the address it always had.
        $r->group('', static function (RouteCollection $comments): void {
            CommentRoutes::register($comments, '/album/photo/{id:number}/comments', AlbumCommentSubject::TYPE, 'album.photo.comments');
        })
            ->addMiddleware(AlbumCommentReadMiddleware::class)
            ->addMiddleware(AuthorizedUserMiddleware::class);

        // Single photo viewer (POST handles the password form for protected albums).
        $r->map(['GET', 'POST'], '/album/photo/{img:number}', ShowPhotoController::class)->name('album.photo');

        // Album viewer (POST handles the password form for protected albums).
        $r->post('/album/{al:number}/lock', [ShowAlbumController::class, 'lock'])->name('album.album.lock');
        $r->map(['GET', 'POST'], '/album/{al:number}', ShowAlbumController::class)->name('album.show');
    });
    $albumGroup->addMiddleware(AuthorizedUserMiddleware::class);

    // The settings change the site as a whole, so they are for whoever manages its settings.
    $settings = $router->group('', function (RouteCollection $r): void {
        $r->get(AlbumSettingsController::URL, [AlbumSettingsController::class, 'form'])->name('album.admin.settings');
        $r->post(AlbumSettingsController::URL, [AlbumSettingsController::class, 'save'])->name('album.admin.settings.save');
    });
    $settings->permission(CorePermissions::ADMIN_SETTINGS_MANAGE)->adminArea();
};
