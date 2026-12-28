<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\Services\SmileyDialogResponder;
use Johncms\Smilies\Application\UseCases\DeleteSmiliesUseCase;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\System\i18n\LocalizedText;

final readonly class SmileySetDeleteController
{
    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private DeleteSmiliesUseCase $deleteSmilies,
        private SmileyDialogResponder $dialogs,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        $set = $this->smilies->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');

        if ($request->isPost()) {
            $this->deleteSmilies->deleteSet($set);
            $this->session->flash('success_message', __('The category was deleted'));
            redirect(SmileySetListController::URL);
        }

        return $this->dialogs->respond($request->isXmlHttpRequest(), '@admin/smiley-set-delete-dialog.twig', [
            'title'     => __('Delete the category'),
            'name'      => $this->localizedText->pick($set->names),
            'count'     => $this->smilies->countSmilies($id),
            'action'    => SmileySetListController::URL . '/' . $id . '/delete',
            'close_url' => SmileySetListController::URL,
        ]);
    }
}
