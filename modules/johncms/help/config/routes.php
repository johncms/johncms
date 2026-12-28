<?php

declare(strict_types=1);

use Johncms\Modules\Help\Application\Controllers\Admin\AvatarBulkController;
use Johncms\Modules\Help\Application\Controllers\Admin\AvatarSetController;
use Johncms\Modules\Help\Application\Controllers\Admin\AvatarSetDeleteController;
use Johncms\Modules\Help\Application\Controllers\Admin\AvatarSetFormController;
use Johncms\Modules\Help\Application\Controllers\Admin\AvatarSetListController;
use Johncms\Modules\Help\Application\Controllers\Admin\AvatarSetOrderController;
use Johncms\Modules\Help\Application\Controllers\Admin\AvatarUploadController;
use Johncms\Modules\Help\Application\Controllers\AdminSmiliesController;
use Johncms\Modules\Help\Application\Controllers\AvatarCatalogController;
use Johncms\Modules\Help\Application\Controllers\AvatarListController;
use Johncms\Modules\Help\Application\Controllers\ForumRulesController;
use Johncms\Modules\Help\Application\Controllers\HelpIndexController;
use Johncms\Modules\Help\Application\Controllers\MySmiliesController;
use Johncms\Modules\Help\Application\Controllers\SetAvatarController;
use Johncms\Modules\Help\Application\Controllers\SetMySmiliesController;
use Johncms\Modules\Help\Application\Controllers\SmiliesCatalogController;
use Johncms\Modules\Help\Application\Controllers\UserSmiliesController;
use Johncms\Modules\Help\Application\Services\HelpPermissions;
use Johncms\Router\RouteCollection;

return static function (RouteCollection $router): void {
    $router->get('/help', HelpIndexController::class)->name('help.index');

    $router->get('/help/forum', ForumRulesController::class)->name('help.forum');
    $router->get('/help/smilies', SmiliesCatalogController::class)->name('help.smilies');
    $router->get('/help/smilies/my', MySmiliesController::class)->name('help.smilies_my');
    $router->get('/help/smilies/admin', AdminSmiliesController::class)->name('help.smilies_admin');
    $router->post('/help/smilies/set', SetMySmiliesController::class)->name('help.smilies_set');
    $router->get('/help/smilies/{cat}', UserSmiliesController::class)->name('help.smilies_cat');
    $router->get('/help/avatars', AvatarCatalogController::class)->name('help.avatars');
    $router->get('/help/avatars/{id:number}', AvatarListController::class)->name('help.avatars_list');
    $router->map(['GET', 'POST'], '/help/avatars/{id:number}/set/{avatar:number}', SetAvatarController::class)->name('help.avatars_set');

    // Admin: the catalogue of avatars.
    $router->group('', function (RouteCollection $r): void {
        $r->get('/admin/avatars', AvatarSetListController::class)->name('admin.avatars');
        $r->get('/admin/avatars/new', [AvatarSetFormController::class, 'create'])->name('admin.avatars.new');
        $r->post('/admin/avatars/new', [AvatarSetFormController::class, 'store'])->name('admin.avatars.store');
        $r->get('/admin/avatars/{id:number}', AvatarSetController::class)->name('admin.avatars.set');
        $r->get('/admin/avatars/{id:number}/edit', [AvatarSetFormController::class, 'edit'])->name('admin.avatars.edit');
        $r->post('/admin/avatars/{id:number}/edit', [AvatarSetFormController::class, 'update'])->name('admin.avatars.update');
        $r->post('/admin/avatars/{id:number}/order', AvatarSetOrderController::class)->name('admin.avatars.order');
        $r->map(['GET', 'POST'], '/admin/avatars/{id:number}/delete', AvatarSetDeleteController::class)->name('admin.avatars.delete');
        $r->post('/admin/avatars/{id:number}/upload', AvatarUploadController::class)->name('admin.avatars.upload');
        $r->post('/admin/avatars/{id:number}/bulk', AvatarBulkController::class)->name('admin.avatars.bulk');
    })->permission(HelpPermissions::MANAGE_AVATARS)->adminArea();
};
