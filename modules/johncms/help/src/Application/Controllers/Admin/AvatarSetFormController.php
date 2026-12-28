<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Application\Exceptions\AvatarSetFormException;
use Johncms\Modules\Help\Application\UseCases\SaveAvatarSetUseCase;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\NavChain;

/**
 * The name of a set of avatars and whether the members see it. Saving leads to the pictures.
 */
final readonly class AvatarSetFormController
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private SaveAvatarSetUseCase $saveSet,
        private NavChain $navChain,
        private Session $session,
    ) {
    }

    public function create(): ViewResponse
    {
        return $this->render(null, '', true, []);
    }

    public function store(Request $request): ViewResponse
    {
        $name = $request->body('name');
        $active = $request->hasBody('active');

        try {
            $set = $this->saveSet->create($name, $active);
        } catch (AvatarSetFormException $exception) {
            return $this->render(null, $name, $active, $exception->errors);
        }

        $this->session->flash('success_message', __('The set was created. Now add the pictures.'));
        redirect(AvatarSetListController::URL . '/' . $set->id);
    }

    public function edit(int $id): ViewResponse
    {
        $set = $this->set($id);

        return $this->render($set, $set->name, $set->active, []);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $set = $this->set($id);
        $name = $request->body('name');
        $active = $request->hasBody('active');

        try {
            $this->saveSet->update($set, $name, $active);
        } catch (AvatarSetFormException $exception) {
            return $this->render($set, $name, $active, $exception->errors);
        }

        $this->session->flash('success_message', __('The set was saved'));
        redirect(AvatarSetListController::URL . '/' . $set->id);
    }

    private function set(int $id): AvatarSet
    {
        return $this->catalog->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    /** @param array<string, list<string>> $errors */
    private function render(?AvatarSet $set, string $name, bool $active, array $errors): ViewResponse
    {
        $title = $set === null ? __('New set') : __('Edit the set');
        $setUrl = AvatarSetListController::URL . '/' . $set?->id;

        $this->navChain->add(__('Avatars'), AvatarSetListController::URL);
        if ($set !== null) {
            $this->navChain->add($set->name, $setUrl);
        }
        $this->navChain->add($title);

        return new ViewResponse('@help/admin/avatar-set-form.twig', [
            'title'       => $title,
            'page_title'  => $title,
            'sys_menu'    => ['avatars' => true],
            'form_action' => $set === null ? AvatarSetListController::URL . '/new' : $setUrl . '/edit',
            'cancel_url'  => $set === null ? AvatarSetListController::URL : $setUrl,
            'fields'      => ['name' => $name, 'active' => $active],
            'name_length' => SaveAvatarSetUseCase::NAME_LENGTH,
            'errors'      => $errors,
        ]);
    }
}
