<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\UploadedFileMapper;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Smilies\Application\DTO\SmileyFormDTO;
use Johncms\Smilies\Application\Exceptions\SmileyFormException;
use Johncms\Smilies\Application\UseCases\SaveSmileyUseCase;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\System\i18n\LocalizedText;

/** One smiley: its codes, picture and category. */
final readonly class SmileyFormController
{
    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private SmileyFilesInterface $files,
        private SaveSmileyUseCase $saveSmiley,
        private UploadedFileMapper $uploads,
        private NavChain $navChain,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function edit(int $id, int $smiley): ViewResponse
    {
        $edited = $this->smiley($id, $smiley);

        return $this->render($edited, new SmileyFormDTO(
            code: $edited->mainCode(),
            otherCodes: $edited->otherCodes(),
            setId: $edited->set_id,
            active: $edited->active,
        ));
    }

    public function update(Request $request, int $id, int $smiley): ViewResponse
    {
        $edited = $this->smiley($id, $smiley);
        $form = new SmileyFormDTO(
            code: $request->body('code'),
            otherCodes: preg_split('/[\s,]+/u', mb_scrub($request->body('other_codes')), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            setId: $request->bodyInt('set'),
            active: $request->hasBody('active'),
            picture: $this->uploads->fromField($request->files->get('picture'))[0] ?? null,
        );

        try {
            $this->saveSmiley->execute($edited, $form);
        } catch (SmileyFormException $exception) {
            return $this->render($edited, $form, $exception->errors);
        }

        $this->session->flash('success_message', __('The smiley was saved'));
        redirect(SmileySetListController::URL . '/' . $form->setId);
    }

    private function smiley(int $setId, int $id): Smiley
    {
        $smiley = $this->smilies->findSmiley($id);

        return $smiley !== null && $smiley->set_id === $setId ? $smiley : pageNotFound('@admin/pages/errors/404.twig');
    }

    /** @param array<string, list<string>> $errors By the field. */
    private function render(Smiley $smiley, SmileyFormDTO $form, array $errors = []): ViewResponse
    {
        $title = __('Edit the smiley');
        $sets = $this->smilies->getSets();
        $set = $sets->firstWhere('id', $smiley->set_id);
        $setUrl = SmileySetListController::URL . '/' . $smiley->set_id;

        $this->navChain->add(__('Smilies'), SmileySetListController::URL);
        $this->navChain->add($set === null ? '' : $this->localizedText->pick($set->names), $setUrl);
        $this->navChain->add($title);

        return new ViewResponse('@admin/smiley-form.twig', [
            'title'       => $title,
            'page_title'  => $title,
            'sys_menu'    => ['emoticons' => true],
            'form_action' => $setUrl . '/' . $smiley->id . '/edit',
            'cancel_url'  => $setUrl,
            'picture'     => $this->files->url($smiley->path),
            'code'        => $form->code,
            'other_codes' => implode(' ', $form->otherCodes),
            'active'      => $form->active,
            'set_id'      => $form->setId,
            'sets'        => $sets
                ->map(fn (SmileySet $item): array => ['id' => $item->id, 'name' => $this->localizedText->pick($item->names)])
                ->values()
                ->all(),
            'max_bytes'   => SmileyFilesInterface::MAX_BYTES,
            'max_side'    => SmileyFilesInterface::MAX_SIDE,
            'max_label'   => format_size(SmileyFilesInterface::MAX_BYTES),
            'errors'      => $errors,
        ]);
    }
}
