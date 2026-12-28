<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\Services\AdminLanguageOptions;
use Johncms\NavChain;
use Johncms\Smilies\Application\Exceptions\SmileySetFormException;
use Johncms\Smilies\Application\UseCases\SaveSmileySetUseCase;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\System\i18n\LocalizedText;

/** The name of a category of the smilies, who may use it and whether it is offered. */
final readonly class SmileySetFormController
{
    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private SaveSmileySetUseCase $saveSet,
        private AdminLanguageOptions $languages,
        private NavChain $navChain,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function create(): ViewResponse
    {
        return $this->render(null, [], false, true);
    }

    public function store(Request $request): ViewResponse
    {
        $names = $this->languages->texts($request->bodyList('name'));
        $staff = $request->hasBody('staff');
        $active = $request->hasBody('active');

        try {
            $set = $this->saveSet->create($names, $this->languages->active(), $staff, $active);
        } catch (SmileySetFormException $exception) {
            return $this->render(null, $names, $staff, $active, $exception->errors, $request->body('name_language'));
        }

        $this->session->flash('success_message', __('The category was created. Now add the pictures.'));
        redirect(SmileySetListController::URL . '/' . $set->id);
    }

    public function edit(int $id): ViewResponse
    {
        $set = $this->set($id);

        return $this->render($set, $set->names, $set->staff, $set->active);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $set = $this->set($id);
        $names = $this->languages->texts($request->bodyList('name'));
        $staff = $request->hasBody('staff');
        $active = $request->hasBody('active');

        try {
            $this->saveSet->update($set, $names, $this->languages->active(), $staff, $active);
        } catch (SmileySetFormException $exception) {
            return $this->render($set, $names, $staff, $active, $exception->errors, $request->body('name_language'));
        }

        $this->session->flash('success_message', __('The category was saved'));
        redirect(SmileySetListController::URL . '/' . $set->id);
    }

    private function set(int $id): SmileySet
    {
        return $this->smilies->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    /**
     * @param array<string, string>       $names    By the code of the language.
     * @param array<string, list<string>> $errors   By the code of the language.
     * @param string                      $language The one the administrator was writing in.
     */
    private function render(?SmileySet $set, array $names, bool $staff, bool $active, array $errors = [], string $language = ''): ViewResponse
    {
        $title = $set === null ? __('New category') : __('Edit the category');
        $setUrl = SmileySetListController::URL . '/' . $set?->id;

        $this->navChain->add(__('Smilies'), SmileySetListController::URL);
        if ($set !== null) {
            $this->navChain->add($this->localizedText->pick($set->names), $setUrl);
        }
        $this->navChain->add($title);

        return new ViewResponse('@admin/smiley-set-form.twig', [
            'title'            => $title,
            'page_title'       => $title,
            'sys_menu'         => ['emoticons' => true],
            'form_action'      => $set === null ? SmileySetListController::URL . '/new' : $setUrl . '/edit',
            'cancel_url'       => $set === null ? SmileySetListController::URL : $setUrl,
            'names'            => $names,
            'staff'            => $staff,
            'active'           => $active,
            'name_length'      => SaveSmileySetUseCase::NAME_LENGTH,
            'languages'        => $this->languages->languages(),
            // A mistake in a language that is not open would not be seen.
            'active_language'  => $this->languages->active($errors === [] || isset($errors[$language]) ? $language : (string) array_key_first($errors)),
            'default_language' => $this->languages->defaultLanguage(),
            'languages_url'    => AdminLanguageOptions::LANGUAGES_URL,
            'errors'           => $errors,
        ]);
    }
}
