<?php

declare(strict_types=1);

use Johncms\Modules\Downloads\Application\Controllers\Admin\CategoryFormController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\CategoryOrderController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\DeleteCategoryController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\DownloadsSettingsController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\FileAttachmentsController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\FileBulkController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\FileController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\FileListController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\FileMoveController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\ImportFileController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\MaintenanceController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\ModerationController;
use Johncms\Modules\Downloads\Application\Controllers\Admin\SectionListController;
use Johncms\Modules\Downloads\Application\Controllers\DownloadPathController;
use Johncms\Modules\Downloads\Application\Controllers\IndexController;
use Johncms\Modules\Downloads\Application\Controllers\CommentsReviewController;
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
use Johncms\Modules\Downloads\Application\Comments\DownloadsCommentSubject;
use Johncms\Modules\Downloads\Application\Middlewares\DownloadsAccessMiddleware;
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

    // The downloads in the panel: admin.access lets the visitor into the panel, the permission of the
    // module opens this section of it.
    $admin = $router->group('', function (RouteCollection $r): void {
        // The downloads open on the list of the files: it is what the staff look for most.
        $r->get('/admin/downloads', FileListController::class)->name('downloads.admin.index');
        $r->get('/admin/downloads/sections', SectionListController::class)->name('downloads.admin.sections');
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
        // Moving files asks its own permission inside: the choice of the action is in the form.
        $r->post('/admin/downloads/bulk', FileBulkController::class)->name('downloads.admin.files.bulk');
        $r->get('/admin/downloads/files/{id:number}', [FileController::class, 'edit'])->name('downloads.admin.files.edit');
        $r->post('/admin/downloads/files/{id:number}', [FileController::class, 'update'])->name('downloads.admin.files.update');
        $r->get('/admin/downloads/files/{id:number}/delete', [FileController::class, 'deleteDialog'])->name('downloads.admin.files.delete');
        $r->post('/admin/downloads/files/{id:number}/delete', [FileController::class, 'delete'])->name('downloads.admin.files.delete.run');
        $r->post('/admin/downloads/files/{id:number}/screenshots', [FileAttachmentsController::class, 'uploadScreenshot'])->name('downloads.admin.files.screenshots');
        $r->get('/admin/downloads/files/{id:number}/screenshots/{name}/delete', [FileAttachmentsController::class, 'deleteScreenshotDialog'])
            ->name('downloads.admin.files.screenshots.delete')
            ->requirements(['name' => '[A-Za-z0-9_.\-]+']);
        $r->post('/admin/downloads/files/{id:number}/screenshots/{name}/delete', [FileAttachmentsController::class, 'deleteScreenshot'])
            ->name('downloads.admin.files.screenshots.delete.run')
            ->requirements(['name' => '[A-Za-z0-9_.\-]+']);
        $r->post('/admin/downloads/files/{id:number}/attachments', [FileAttachmentsController::class, 'upload'])->name('downloads.admin.files.attachments');
        $r->get('/admin/downloads/files/{id:number}/attachments/{attachmentId:number}/rename', [FileAttachmentsController::class, 'renameDialog'])
            ->name('downloads.admin.files.attachments.rename');
        $r->post('/admin/downloads/files/{id:number}/attachments/{attachmentId:number}/rename', [FileAttachmentsController::class, 'rename'])
            ->name('downloads.admin.files.attachments.rename.run');
        $r->get('/admin/downloads/files/{id:number}/attachments/{attachmentId:number}/delete', [FileAttachmentsController::class, 'deleteDialog'])
            ->name('downloads.admin.files.attachments.delete');
        $r->post('/admin/downloads/files/{id:number}/attachments/{attachmentId:number}/delete', [FileAttachmentsController::class, 'delete'])
            ->name('downloads.admin.files.attachments.delete.run');
        $r->get('/admin/downloads/categories/new', [CategoryFormController::class, 'create'])->name('downloads.admin.categories.new');
        $r->post('/admin/downloads/categories/new', [CategoryFormController::class, 'store'])->name('downloads.admin.categories.store');
        $r->get('/admin/downloads/categories/{id:number}/edit', [CategoryFormController::class, 'edit'])->name('downloads.admin.categories.edit');
        $r->post('/admin/downloads/categories/{id:number}/edit', [CategoryFormController::class, 'update'])->name('downloads.admin.categories.update');
        $r->post('/admin/downloads/categories/{id:number}/order', CategoryOrderController::class)->name('downloads.admin.categories.order');
        $r->get('/admin/downloads/categories/{id:number}/delete', [DeleteCategoryController::class, 'index'])->name('downloads.admin.categories.delete');
        $r->post('/admin/downloads/categories/{id:number}/delete', [DeleteCategoryController::class, 'delete'])->name('downloads.admin.categories.delete.run');
    });
    $admin->permission(DownloadsPermissions::MODERATE)->adminArea();

    // Moving a file is a permission of its own, for those who keep the order of the sections.
    $move = $router->group('', function (RouteCollection $r): void {
        $r->get('/admin/downloads/files/{id:number}/move', [FileMoveController::class, 'form'])->name('downloads.admin.files.move');
        $r->post('/admin/downloads/files/{id:number}/move', [FileMoveController::class, 'move'])->name('downloads.admin.files.move.run');
    });
    $move->permission(DownloadsPermissions::FILE_MOVE)->adminArea();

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
