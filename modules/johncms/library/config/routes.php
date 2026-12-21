<?php

declare(strict_types=1);

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\Library\Application\Controllers\Admin\ArticleActionsController;
use Johncms\Modules\Library\Application\Controllers\Admin\ArticleBulkController;
use Johncms\Modules\Library\Application\Controllers\Admin\ArticleFormController;
use Johncms\Modules\Library\Application\Controllers\Admin\ArticleListController;
use Johncms\Modules\Library\Application\Controllers\Admin\DeleteSectionController;
use Johncms\Modules\Library\Application\Controllers\Admin\LibrarySettingsController;
use Johncms\Modules\Library\Application\Controllers\Admin\LibrarySlugController;
use Johncms\Modules\Library\Application\Controllers\Admin\SectionFormController;
use Johncms\Modules\Library\Application\Controllers\Admin\SectionListController;
use Johncms\Modules\Library\Application\Controllers\Admin\SectionOrderController;
use Johncms\Modules\Library\Application\Controllers\LibraryIndexController;
use Johncms\Modules\Library\Application\Controllers\LibraryPathController;
use Johncms\Modules\Library\Application\Controllers\SectionController;
use Johncms\Modules\Library\Application\Controllers\LatestCommentsController;
use Johncms\Modules\Library\Application\Controllers\TagsController;
use Johncms\Modules\Library\Application\Controllers\CreateArticleController;
use Johncms\Modules\Library\Application\Controllers\DownloadArticleController;
use Johncms\Modules\Library\Application\Controllers\EditArticleController;
use Johncms\Modules\Library\Application\Controllers\NewArticlesController;
use Johncms\Modules\Library\Application\Controllers\SearchController;
use Johncms\Modules\Library\Application\Controllers\TopController;
use Johncms\Modules\Library\Application\Controllers\VoteArticleController;
use Johncms\Modules\Library\Application\Middlewares\LibraryAccessMiddleware;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Router\RouteCollection;
use Johncms\Comments\CommentRoutes;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;

return static function (RouteCollection $router): void {
    $router->group('', function (RouteCollection $r): void {
        $r->get('/library/top', TopController::class)->name('library.top');
        $r->get('/library/new', NewArticlesController::class)->name('library.new');
        $r->get('/library/search', SearchController::class)->name('library.search');
        $r->map(['GET', 'POST'], '/library/article/create', CreateArticleController::class)->name('library.article.create');
        // The discussion of an article: the comments of the core, under the address it always had.
        CommentRoutes::register($r, '/library/article/{id:number}/comments', LibraryCommentSubject::TYPE, 'library.article.comments');
        $r->get('/library/tags', TagsController::class)->name('library.tags');
        $r->get('/library/latest-comments', LatestCommentsController::class)->name('library.latest-comments');
        $r->post('/library/article/{id:number}/vote', VoteArticleController::class)->name('library.article.vote');
        $r->get('/library/article/{id:number}/download/{type}', DownloadArticleController::class)->name('library.article.download');
        $r->map(['GET', 'POST'], '/library/article/{id:number}/edit', EditArticleController::class)->name('library.article.edit');

        $r->get('/library', LibraryIndexController::class)->name('library.index');
        $r->get('/library/{libraryPath}', LibraryPathController::class)
            ->name('library.path')
            ->requirements(['libraryPath' => '[a-z0-9\\-/]+']);
    })
        ->addMiddleware(LibraryAccessMiddleware::class);

    // The library in the panel: admin.access lets the visitor into the panel, the permission of the
    // module opens this section of it.
    $admin = $router->group('', function (RouteCollection $r): void {
        // The library opens on the list of its articles.
        $r->get('/admin/library', ArticleListController::class)->name('library.admin.index');
        $r->get('/admin/library/sections', SectionListController::class)->name('library.admin.sections');
        $r->get('/admin/library/sections/new', [SectionFormController::class, 'create'])->name('library.admin.sections.new');
        $r->post('/admin/library/sections/new', [SectionFormController::class, 'store'])->name('library.admin.sections.store');
        $r->get('/admin/library/sections/{id:number}/edit', [SectionFormController::class, 'edit'])->name('library.admin.sections.edit');
        $r->post('/admin/library/sections/{id:number}/edit', [SectionFormController::class, 'update'])->name('library.admin.sections.update');
        $r->post('/admin/library/sections/{id:number}/order', SectionOrderController::class)->name('library.admin.sections.order');
        $r->get('/admin/library/sections/{id:number}/delete', [DeleteSectionController::class, 'dialog'])->name('library.admin.sections.delete');
        $r->post('/admin/library/sections/{id:number}/delete', [DeleteSectionController::class, 'delete'])->name('library.admin.sections.delete.run');
        // The queue of the moderators is the list of the articles narrowed to it (?status=awaiting).
        $r->get('/admin/library/articles/new', [ArticleFormController::class, 'create'])->name('library.admin.articles.new');
        $r->post('/admin/library/articles/new', [ArticleFormController::class, 'store'])->name('library.admin.articles.store');
        $r->get('/admin/library/articles/{id:number}/edit', [ArticleFormController::class, 'edit'])->name('library.admin.articles.edit');
        $r->post('/admin/library/articles/{id:number}/edit', [ArticleFormController::class, 'update'])->name('library.admin.articles.update');
        $r->get('/admin/library/articles/publish-all', [ArticleActionsController::class, 'publishAllDialog'])->name('library.admin.articles.publish_all');
        $r->post('/admin/library/articles/publish-all', [ArticleActionsController::class, 'publishAll'])->name('library.admin.articles.publish_all.run');
        $r->post('/admin/library/articles/bulk', ArticleBulkController::class)->name('library.admin.articles.bulk');
        $r->post('/admin/library/articles/{id:number}/publish', [ArticleActionsController::class, 'publish'])->name('library.admin.articles.publish');
        $r->post('/admin/library/articles/{id:number}/unpublish', [ArticleActionsController::class, 'unpublish'])->name('library.admin.articles.unpublish');
        $r->get('/admin/library/articles/{id:number}/delete', [ArticleActionsController::class, 'deleteDialog'])->name('library.admin.articles.delete');
        $r->post('/admin/library/articles/{id:number}/delete', [ArticleActionsController::class, 'delete'])->name('library.admin.articles.delete.run');
        $r->get('/admin/library/articles/{id:number}/cover/delete', [ArticleActionsController::class, 'deleteCoverDialog'])
            ->name('library.admin.articles.cover.delete');
        $r->post('/admin/library/articles/{id:number}/cover/delete', [ArticleActionsController::class, 'deleteCover'])
            ->name('library.admin.articles.cover.delete.run');
        // The address the form of a section or of an article makes of its title while it is typed.
        $r->post('/admin/library/slug', LibrarySlugController::class)->name('library.admin.slug');
    });
    $admin->permission(LibraryPermissions::MODERATE)->adminArea();

    // The settings change the site as a whole, so they are for whoever manages its settings.
    $settings = $router->group('', function (RouteCollection $r): void {
        $r->get('/admin/library/settings', [LibrarySettingsController::class, 'form'])->name('library.admin.settings');
        $r->post('/admin/library/settings', [LibrarySettingsController::class, 'save'])->name('library.admin.settings.save');
    });
    $settings->permission(CorePermissions::ADMIN_SETTINGS_MANAGE)->adminArea();
};
