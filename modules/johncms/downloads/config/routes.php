<?php

declare(strict_types=1);

use Johncms\Modules\Downloads\Application\Controllers\AdditionalFilesController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\CategoryFormController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\CategoryOrderController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\DeleteCategoryController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\DownloadsDashboardController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\DownloadsSettingsController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\ImportFileController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\MaintenanceController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\ModerationController;
use Johncms\Modules\Downloads\Application\Controllers\DownloadPathController;
use Johncms\Modules\Downloads\Application\Controllers\IndexController;
use Johncms\Modules\Downloads\Application\Controllers\CommentsReviewController;
use Johncms\Modules\Downloads\Application\Controllers\DeleteFileController;
use Johncms\Modules\Downloads\Application\Controllers\EditFileController;
use Johncms\Modules\Downloads\Application\Controllers\MoveFileController;
use Johncms\Modules\Downloads\Application\Controllers\EditScreenController;
use Johncms\Modules\Downloads\Application\Controllers\FavoritesController;
use Johncms\Modules\Downloads\Application\Controllers\FilePreviewController;
use Johncms\Modules\Downloads\Application\Controllers\FilesUploadController;
use Johncms\Modules\Downloads\Application\Controllers\LoadFileController;
use Johncms\Modules\Downloads\Application\Controllers\NewFilesController;
use Johncms\Modules\Downloads\Application\Controllers\SearchController;
use Johncms\Modules\Downloads\Application\Controllers\TopFilesController;
use Johncms\Modules\Downloads\Application\Controllers\TopUsersController;
use Johncms\Modules\Downloads\Application\Controllers\UserFilesController;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Comments\CommentRoutes;
use Johncms\Http\Middleware\RequireConfirmationMiddleware;
use Johncms\Modules\Downloads\Application\Comments\DownloadsCommentSubject;
use Johncms\Modules\Downloads\Application\Middlewares\DownloadsAccessMiddleware;
use Johncms\Modules\Downloads\Application\Middlewares\DownloadsAdminMiddleware;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Router\RouteCollection;

return static function (RouteCollection $router): void {
    $router->group('', function (RouteCollection $r): void {
        $r->get('/downloads/comments-review', CommentsReviewController::class)->name('downloads.comments_review');
        $r->get('/downloads/favorites', FavoritesController::class)->name('downloads.favorites');
        $r->get('/downloads/new', NewFilesController::class)->name('downloads.new_files');
        $r->get('/downloads/top', TopFilesController::class)->name('downloads.top_files');
        $r->get('/downloads/top/{sort}', TopFilesController::class)->name('downloads.top_files_sort');
        $r->get('/downloads/search', SearchController::class)->name('downloads.search');
        $r->get('/downloads/top-users', TopUsersController::class)->name('downloads.top_users');
        $r->get('/downloads/user-files/{id:number}', UserFilesController::class)->name('downloads.user_files');
        $r->get('/downloads/load/{id:number}', LoadFileController::class)->name('downloads.load_file');
        // Previews are generated once and cached on disk; they are addressed by file id so
        // that no part of a path ever comes from the request.
        $r->get('/downloads/preview/{id:number}', [FilePreviewController::class, 'file'])->name('downloads.file_preview')->mediaRequest();
        $r->get('/downloads/preview/{id:number}/{name}', [FilePreviewController::class, 'screen'])
            ->name('downloads.screen_preview')
            ->mediaRequest()
            ->requirements(['name' => '[A-Za-z0-9_.\-]+']);
        // The discussion of a file: the comments of the core, under the address it always had.
        CommentRoutes::register($r, '/downloads/comments/{id:number}', DownloadsCommentSubject::TYPE, 'downloads.file_comments');
        $r->map(['GET', 'POST'], '/downloads/upload/{id:number}', FilesUploadController::class)->name('downloads.upload');

        $r->map(['GET', 'POST'], '/downloads', IndexController::class)->name('downloads.index');
    })
        ->addMiddleware(DownloadsAccessMiddleware::class);

    $router->group('', function (RouteCollection $r): void {
        $r->post('/downloads/delete-file/{id:number}', DeleteFileController::class)
            ->name('downloads.delete_file')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->map(['GET', 'POST'], '/downloads/edit-file/{id:number}', EditFileController::class)->name('downloads.edit_file');
        $r->map(['GET', 'POST'], '/downloads/edit-screen/{id:number}', EditScreenController::class)->name('downloads.edit_screen');
        $r->post('/downloads/edit-screen/{id:number}/delete', [EditScreenController::class, 'delete'])
            ->name('downloads.delete_screen')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->map(['GET', 'POST'], '/downloads/additional-files/{id:number}', AdditionalFilesController::class)->name('downloads.additional_files');
        $r->post('/downloads/additional-files/{id:number}/delete', [AdditionalFilesController::class, 'delete'])
            ->name('downloads.delete_additional_file')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->map(['GET', 'POST'], '/downloads/move-file/{id:number}', MoveFileController::class)
            ->name('downloads.move_file')
            ->addMiddleware(RequireConfirmationMiddleware::class);
    })
        ->addMiddleware(DownloadsAccessMiddleware::class)
        ->addMiddleware(DownloadsAdminMiddleware::class);

    // The downloads in the panel: admin.access lets the visitor into the panel, the permission of the
    // module opens this section of it.
    $admin = $router->group('', function (RouteCollection $r): void {
        $r->get('/admin/downloads', DownloadsDashboardController::class)->name('downloads.admin.index');
        $r->get('/admin/downloads/maintenance', [MaintenanceController::class, 'index'])->name('downloads.admin.maintenance');
        $r->post('/admin/downloads/maintenance', [MaintenanceController::class, 'scan'])->name('downloads.admin.maintenance.scan');
        $r->get('/admin/downloads/maintenance/clean', [MaintenanceController::class, 'cleanDialog'])->name('downloads.admin.maintenance.clean');
        $r->post('/admin/downloads/maintenance/clean', [MaintenanceController::class, 'clean'])->name('downloads.admin.maintenance.clean.run');
        $r->post('/admin/downloads/maintenance/recount', [MaintenanceController::class, 'recount'])->name('downloads.admin.maintenance.recount');
        $r->get('/admin/downloads/maintenance/{id:number}/import', [ImportFileController::class, 'form'])->name('downloads.admin.maintenance.import');
        $r->post('/admin/downloads/maintenance/{id:number}/import', [ImportFileController::class, 'store'])->name('downloads.admin.maintenance.import.run');
        $r->get('/admin/downloads/moderation', [ModerationController::class, 'index'])->name('downloads.admin.moderation');
        $r->post('/admin/downloads/moderation/{id:number}/accept', [ModerationController::class, 'accept'])->name('downloads.admin.moderation.accept');
        $r->get('/admin/downloads/moderation/{id:number}/delete', [ModerationController::class, 'deleteDialog'])->name('downloads.admin.moderation.delete');
        $r->post('/admin/downloads/moderation/{id:number}/delete', [ModerationController::class, 'delete'])->name('downloads.admin.moderation.delete.run');
        $r->get('/admin/downloads/moderation/accept-all', [ModerationController::class, 'acceptAllDialog'])->name('downloads.admin.moderation.accept_all.dialog');
        $r->post('/admin/downloads/moderation/accept-all', [ModerationController::class, 'acceptAll'])->name('downloads.admin.moderation.accept_all');
        $r->get('/admin/downloads/categories/new', [CategoryFormController::class, 'create'])->name('downloads.admin.categories.new');
        $r->post('/admin/downloads/categories/new', [CategoryFormController::class, 'store'])->name('downloads.admin.categories.store');
        $r->get('/admin/downloads/categories/{id:number}/edit', [CategoryFormController::class, 'edit'])->name('downloads.admin.categories.edit');
        $r->post('/admin/downloads/categories/{id:number}/edit', [CategoryFormController::class, 'update'])->name('downloads.admin.categories.update');
        $r->post('/admin/downloads/categories/{id:number}/order', CategoryOrderController::class)->name('downloads.admin.categories.order');
        $r->get('/admin/downloads/categories/{id:number}/delete', [DeleteCategoryController::class, 'index'])->name('downloads.admin.categories.delete');
        $r->post('/admin/downloads/categories/{id:number}/delete', [DeleteCategoryController::class, 'delete'])->name('downloads.admin.categories.delete.run');
    });
    $admin->permission(DownloadsPermissions::MODERATE)->adminArea();

    // The settings change the site as a whole, so they are for whoever manages its settings.
    $settings = $router->group('', function (RouteCollection $r): void {
        $r->get('/admin/downloads/settings', [DownloadsSettingsController::class, 'form'])->name('downloads.admin.settings');
        $r->post('/admin/downloads/settings', [DownloadsSettingsController::class, 'save'])->name('downloads.admin.settings.save');
    });
    $settings->permission(CorePermissions::ADMIN_SETTINGS_MANAGE)->adminArea();

    // Slug-based catch-all — must be registered last so specific routes take priority
    $router->group('', function (RouteCollection $r): void {
        $r->map(['GET', 'POST'], '/downloads/{categoryPath}', DownloadPathController::class)->name('downloads.path')->requirements(['categoryPath' => '[a-z0-9\\-/]+']);
    })
        ->addMiddleware(DownloadsAccessMiddleware::class);
};
