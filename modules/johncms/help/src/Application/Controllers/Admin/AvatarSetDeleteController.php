<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\Services\AvatarDialogResponder;
use Johncms\Modules\Help\Application\UseCases\DeleteAvatarSetUseCase;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\System\i18n\LocalizedText;

final readonly class AvatarSetDeleteController
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private DeleteAvatarSetUseCase $deleteSet,
        private AvatarDialogResponder $dialogs,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        $set = $this->catalog->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');

        if ($request->isPost()) {
            $this->deleteSet->execute($set);
            $this->session->flash('success_message', __('The set was deleted'));
            redirect(AvatarSetListController::URL);
        }

        return $this->dialogs->respond($request->isXmlHttpRequest(), '@help/admin/avatar-set-delete-dialog.twig', [
            'title'     => __('Delete the set'),
            'name'      => $this->localizedText->pick($set->names),
            'count'     => $this->catalog->countAvatars($id),
            'action'    => AvatarSetListController::URL . '/' . $id . '/delete',
            'close_url' => AvatarSetListController::URL,
        ]);
    }
}
