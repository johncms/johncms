<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\Services\SmileyDialogResponder;
use Johncms\Smilies\Application\UseCases\ArrangeSmiliesUseCase;
use Johncms\Smilies\Application\UseCases\DeleteSmiliesUseCase;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;

/**
 * What is done at once to the smilies chosen in a category: hiding, showing, moving to another
 * one, or deleting, which is posted twice — the first time it is only asked about.
 */
final readonly class SmileyBulkController
{
    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private SmileyFilesInterface $files,
        private ArrangeSmiliesUseCase $arrange,
        private DeleteSmiliesUseCase $deleteSmilies,
        private SmileyDialogResponder $dialogs,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request, int $id): ViewResponse
    {
        if ($this->smilies->findSet($id) === null) {
            pageNotFound('@admin/pages/errors/404.twig');
        }

        $back = SmileySetListController::URL . '/' . $id;
        $chosen = $this->smilies->getSmiliesByIds($id, array_values(array_filter($request->bodyInts('ids'))));
        // The menu of the categories posts only the chosen one.
        $action = $request->hasBody('target') ? 'move' : $request->body('bulk_action');

        if ($action === 'delete' && ! $request->hasBody('confirmed')) {
            return $this->confirmation($request, $back, $chosen);
        }

        if ($chosen->isEmpty()) {
            $this->session->flash('error_message', __('Choose the smilies first'));
            redirect($back);
        }

        $done = match ($action) {
            'hide', 'show' => $this->setActive($chosen, $action === 'show'),
            'move'         => $this->move($chosen, $request->bodyInt('target')),
            'delete'       => $this->delete($chosen),
            default        => null,
        };
        if ($done === null) {
            $this->session->flash('error_message', $action === 'move' ? __('Choose the category to move the smilies to') : __('Wrong data'));
        } else {
            $this->session->flash('success_message', $done);
        }

        redirect($back);
    }

    /** @param Collection<int, Smiley> $chosen */
    private function setActive(Collection $chosen, bool $active): string
    {
        $this->arrange->setActive($chosen, $active);
        $count = $chosen->count();

        return sprintf(
            $active
                ? n__('%d smiley is shown again.', '%d smilies are shown again.', $count)
                : n__('%d smiley is hidden.', '%d smilies are hidden.', $count),
            $count
        );
    }

    /** @param Collection<int, Smiley> $chosen */
    private function move(Collection $chosen, int $targetId): ?string
    {
        $target = $this->smilies->findSet($targetId);
        if ($target === null) {
            return null;
        }

        $this->arrange->move($chosen, $target);
        $count = $chosen->count();

        return sprintf(n__('%d smiley is moved.', '%d smilies are moved.', $count), $count);
    }

    /** @param Collection<int, Smiley> $chosen */
    private function delete(Collection $chosen): string
    {
        $this->deleteSmilies->execute($chosen);
        $count = $chosen->count();

        return sprintf(n__('%d smiley is deleted.', '%d smilies are deleted.', $count), $count);
    }

    /** @param Collection<int, Smiley> $chosen */
    private function confirmation(Request $request, string $back, Collection $chosen): ViewResponse
    {
        return $this->dialogs->respond($request->isXmlHttpRequest(), '@admin/smilies-delete-dialog.twig', [
            'title'     => __('Delete the smilies'),
            'smilies'   => $chosen
                ->map(fn (Smiley $smiley): array => [
                    'id'      => $smiley->id,
                    'picture' => $this->files->url($smiley->stillPath()),
                    'code'    => $smiley->mainCode(),
                ])
                ->values()
                ->all(),
            'action'    => $chosen->isEmpty() ? '' : $back . '/bulk',
            'close_url' => $back,
        ]);
    }
}
