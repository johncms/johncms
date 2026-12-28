<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\Services\AdminLanguageOptions;
use Johncms\Modules\Help\Application\Exceptions\AvatarSetFormException;
use Johncms\Modules\Help\Application\UseCases\SaveAvatarSetUseCase;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\NavChain;
use Johncms\System\i18n\LocalizedText;

/**
 * The name of a set of avatars and whether the members see it. Saving leads to the pictures.
 */
final readonly class AvatarSetFormController
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private SaveAvatarSetUseCase $saveSet,
        private AdminLanguageOptions $languages,
        private NavChain $navChain,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function create(): ViewResponse
    {
        return $this->render(null, [], true);
    }

    public function store(Request $request): ViewResponse
    {
        $names = $this->languages->texts($request->bodyList('name'));
        $active = $request->hasBody('active');

        try {
            $set = $this->saveSet->create($names, $this->languages->active(), $active);
        } catch (AvatarSetFormException $exception) {
            return $this->render(null, $names, $active, $exception->errors, $request->body('name_language'));
        }

        $this->session->flash('success_message', __('The set was created. Now add the pictures.'));
        redirect(AvatarSetListController::URL . '/' . $set->id);
    }

    public function edit(int $id): ViewResponse
    {
        $set = $this->set($id);

        return $this->render($set, $set->names, $set->active);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $set = $this->set($id);
        $names = $this->languages->texts($request->bodyList('name'));
        $active = $request->hasBody('active');

        try {
            $this->saveSet->update($set, $names, $this->languages->active(), $active);
        } catch (AvatarSetFormException $exception) {
            return $this->render($set, $names, $active, $exception->errors, $request->body('name_language'));
        }

        $this->session->flash('success_message', __('The set was saved'));
        redirect(AvatarSetListController::URL . '/' . $set->id);
    }

    private function set(int $id): AvatarSet
    {
        return $this->catalog->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    /**
     * @param array<string, string>       $names    By the code of the language.
     * @param array<string, list<string>> $errors   By the code of the language.
     * @param string                      $language The one the administrator was writing in.
     */
    private function render(?AvatarSet $set, array $names, bool $active, array $errors = [], string $language = ''): ViewResponse
    {
        $title = $set === null ? __('New set') : __('Edit the set');
        $setUrl = AvatarSetListController::URL . '/' . $set?->id;

        $this->navChain->add(__('Avatars'), AvatarSetListController::URL);
        if ($set !== null) {
            $this->navChain->add($this->localizedText->pick($set->names), $setUrl);
        }
        $this->navChain->add($title);

        return new ViewResponse('@help/admin/avatar-set-form.twig', [
            'title'            => $title,
            'page_title'       => $title,
            'sys_menu'         => ['avatars' => true],
            'form_action'      => $set === null ? AvatarSetListController::URL . '/new' : $setUrl . '/edit',
            'cancel_url'       => $set === null ? AvatarSetListController::URL : $setUrl,
            'names'            => $names,
            'active'           => $active,
            'name_length'      => SaveAvatarSetUseCase::NAME_LENGTH,
            'languages'        => $this->languages->languages(),
            // A mistake in a language that is not open would not be seen.
            'active_language'  => $this->languages->active($errors === [] || isset($errors[$language]) ? $language : (string) array_key_first($errors)),
            'default_language' => $this->languages->defaultLanguage(),
            'languages_url'    => AdminLanguageOptions::LANGUAGES_URL,
            'errors'           => $errors,
        ]);
    }
}
