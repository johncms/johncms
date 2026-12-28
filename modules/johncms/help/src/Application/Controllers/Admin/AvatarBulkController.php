<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\Services\AvatarDialogResponder;
use Johncms\Modules\Help\Application\UseCases\DeleteAvatarsUseCase;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;

/**
 * What is done at once to the avatars chosen in a set: moving them to another set, or deleting
 * them, which is posted twice — the first time it is only asked about.
 */
final readonly class AvatarBulkController
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private DeleteAvatarsUseCase $deleteAvatars,
        private AvatarDialogResponder $dialogs,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        if ($this->catalog->findSet($id) === null) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $back = AvatarSetListController::URL . '/' . $id;
        $avatars = $this->catalog->getAvatarsByIds($id, array_values(array_filter($request->bodyInts('ids'))));
        $delete = $request->body('bulk_action') === 'delete';

        if ($delete && ! $request->hasBody('confirmed')) {
            return $this->confirmation($request, $back, $avatars);
        }

        if ($avatars->isEmpty()) {
            $this->session->flash('error_message', __('Choose the avatars first'));
            redirect($back);
        }

        $count = $avatars->count();
        if ($delete) {
            $this->deleteAvatars->execute($avatars);
            $this->session->flash('success_message', sprintf(n__('%d avatar is deleted.', '%d avatars are deleted.', $count), $count));
            redirect($back);
        }

        $target = $this->catalog->findSet($request->bodyInt('target'));
        if ($target === null) {
            $this->session->flash('error_message', __('Choose the set to move the avatars to'));
            redirect($back);
        }

        $this->catalog->moveAvatars(array_values($avatars->map(static fn (Avatar $avatar): int => $avatar->id)->all()), $target->id);
        $this->session->flash('success_message', sprintf(n__('%d avatar is moved.', '%d avatars are moved.', $count), $count));
        redirect($back);
    }

    /** @param Collection<int, Avatar> $avatars */
    private function confirmation(Request $request, string $back, Collection $avatars): ViewResponse
    {
        return $this->dialogs->respond($request->isXmlHttpRequest(), '@help/admin/avatars-delete-dialog.twig', [
            'title'     => __('Delete the avatars'),
            'avatars'   => $avatars
                ->map(fn (Avatar $avatar): array => ['id' => $avatar->id, 'picture' => $this->files->url($avatar->path)])
                ->values()
                ->all(),
            'action'    => $avatars->isEmpty() ? '' : $back . '/bulk',
            'close_url' => $back,
        ]);
    }
}
