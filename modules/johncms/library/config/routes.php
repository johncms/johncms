<?php

declare(strict_types=1);

use Johncms\Modules\Library\Application\Controllers\Admin\SectionListController;
use Johncms\Modules\Library\Application\Controllers\LibraryIndexController;
use Johncms\Modules\Library\Application\Controllers\LibraryPathController;
use Johncms\Modules\Library\Application\Controllers\MoveSectionController;
use Johncms\Modules\Library\Application\Controllers\SectionController;
use Johncms\Modules\Library\Application\Controllers\PremodController;
use Johncms\Modules\Library\Application\Controllers\LatestCommentsController;
use Johncms\Modules\Library\Application\Controllers\TagsController;
use Johncms\Modules\Library\Application\Controllers\CreateArticleController;
use Johncms\Modules\Library\Application\Controllers\CreateSectionController;
use Johncms\Modules\Library\Application\Controllers\DeleteArticleController;
use Johncms\Modules\Library\Application\Controllers\DeleteArticleImageController;
use Johncms\Modules\Library\Application\Controllers\DeleteSectionController;
use Johncms\Modules\Library\Application\Controllers\DownloadArticleController;
use Johncms\Modules\Library\Application\Controllers\EditArticleController;
use Johncms\Modules\Library\Application\Controllers\EditSectionController;
use Johncms\Modules\Library\Application\Controllers\NewArticlesController;
use Johncms\Modules\Library\Application\Controllers\SearchController;
use Johncms\Modules\Library\Application\Controllers\TopController;
use Johncms\Modules\Library\Application\Controllers\VoteArticleController;
use Johncms\Modules\Library\Application\Middlewares\LibraryAccessMiddleware;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Http\Middleware\RequireConfirmationMiddleware;
use Johncms\Router\RouteCollection;
use Johncms\Comments\CommentRoutes;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;

return static function (RouteCollection $router): void {
    $router->group('', function (RouteCollection $r): void {
        $r->get('/library/top', TopController::class)->name('library.top');
        $r->get('/library/new', NewArticlesController::class)->name('library.new');
        $r->get('/library/search', SearchController::class)->name('library.search');
        $r->map(['GET', 'POST'], '/library/article/create', CreateArticleController::class)->name('library.article.create');
        $r->map(['GET', 'POST'], '/library/section/create', CreateSectionController::class)->name('library.section.create');
        // The discussion of an article: the comments of the core, under the address it always had.
        CommentRoutes::register($r, '/library/article/{id:number}/comments', LibraryCommentSubject::TYPE, 'library.article.comments');
        $r->get('/library/premod', [PremodController::class, 'index'])->name('library.premod');
        $r->post('/library/premod/{id:number}/approve', [PremodController::class, 'approve'])->name('library.premod.approve');
        $r->post('/library/premod/approve-all', [PremodController::class, 'approveAll'])
            ->name('library.premod.approve-all')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->get('/library/tags', TagsController::class)->name('library.tags');
        $r->get('/library/latest-comments', LatestCommentsController::class)->name('library.latest-comments');
        $r->post('/library/section/{id:number}/move', MoveSectionController::class)->name('library.section.move');
        $r->post('/library/article/{id:number}/vote', VoteArticleController::class)->name('library.article.vote');
        $r->get('/library/article/{id:number}/download/{type}', DownloadArticleController::class)->name('library.article.download');
        $r->map(['GET', 'POST'], '/library/article/{id:number}/edit', EditArticleController::class)->name('library.article.edit');
        $r->map(['GET', 'POST'], '/library/section/{id:number}/edit', EditSectionController::class)->name('library.section.edit');
        $r->post('/library/article/{id:number}/delete', DeleteArticleController::class)
            ->name('library.article.delete')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/library/article/{id:number}/image/delete', DeleteArticleImageController::class)
            ->name('library.article.image.delete')
            ->addMiddleware(RequireConfirmationMiddleware::class);
        $r->post('/library/section/{id:number}/delete', DeleteSectionController::class)
            ->name('library.section.delete')
            ->addMiddleware(RequireConfirmationMiddleware::class);

        $r->get('/library', LibraryIndexController::class)->name('library.index');
        $r->get('/library/{libraryPath}', LibraryPathController::class)
            ->name('library.path')
            ->requirements(['libraryPath' => '[a-z0-9\\-/]+']);
    })
        ->addMiddleware(LibraryAccessMiddleware::class);

    // The library in the panel: admin.access lets the visitor into the panel, the permission of the
    // module opens this section of it.
    $admin = $router->group('', function (RouteCollection $r): void {
        // The library opens on the tree of its sections.
        $r->get('/admin/library', SectionListController::class)->name('library.admin.index');
    });
    $admin->permission(LibraryPermissions::MODERATE)->adminArea();
};
