<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\Modules\Library\Application\DTO\SectionFormDTO;
use Johncms\Modules\Library\Application\Exceptions\SectionFormException;
use Johncms\Modules\Library\Application\Sections\LibrarySectionRows;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Application\UseCases\SaveSectionUseCase;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;
use Johncms\NavChain;
use Johncms\Seo\MetaTags;

/**
 * A section of the library in the panel: a new one or a saved one, on the same form.
 */
final readonly class SectionFormController
{
    public function __construct(
        private NavChain $navChain,
        private LibrarySectionRepositoryInterface $sections,
        private LibrarySectionTreeReader $sectionTree,
        private SaveSectionUseCase $saveSection,
        private Session $session,
    ) {
    }

    public function create(Request $request): ViewResponse
    {
        return $this->renderCreate(new SectionFormDTO(parentId: $request->queryInt('parent')), []);
    }

    public function store(Request $request): ViewResponse
    {
        $form = $this->fromRequest($request, linkedByDefault: true);

        try {
            $section = $this->saveSection->create($form);
        } catch (SectionFormException $e) {
            return $this->renderCreate($form, $e->errors);
        }

        $this->session->flash('success_message', __('Section "%s" has been created.', trim($form->title)));
        redirect($this->afterSave($request, (int) $section->getKey()));
    }

    public function edit(int $id): ViewResponse
    {
        $section = $this->section($id);

        return $this->renderEdit($section, new SectionFormDTO(
            parentId: (int) $section->getAttribute('parent'),
            title: (string) $section->getAttribute('name'),
            description: (string) $section->getAttribute('description'),
            holdsSections: (bool) $section->getAttribute('dir'),
            openToMembers: (bool) $section->getAttribute('user_add'),
            slug: (string) $section->getAttribute('slug'),
            // A saved section keeps its address when it is renamed.
            slugLinked: false,
            meta: $section->metaTags(),
        ), []);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $section = $this->section($id);
        $form = $this->fromRequest($request, linkedByDefault: false);

        try {
            $this->saveSection->update($section, $form);
        } catch (SectionFormException $e) {
            return $this->renderEdit($section, $form, $e->errors);
        }

        $this->session->flash('success_message', __('Changes saved successfully.'));
        redirect($this->afterSave($request, $id));
    }

    private function section(int $id): LibraryCategory
    {
        return $this->sections->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function fromRequest(Request $request, bool $linkedByDefault): SectionFormDTO
    {
        return new SectionFormDTO(
            parentId: $request->bodyInt('parent'),
            title: $request->body('title'),
            description: $request->body('description'),
            holdsSections: $request->bodyInt('dir') === 1,
            openToMembers: $request->hasBody('user_add'),
            slug: $request->body('slug'),
            slugLinked: $request->hasBody('slug_binding_present') ? $request->hasBody('slug_linked') : $linkedByDefault,
            meta: new MetaTags($request->body('meta_title'), $request->body('meta_description')),
        );
    }

    private function afterSave(Request $request, int $id): string
    {
        return $request->hasBody('close') ? SectionListController::URL : LibrarySectionRows::BASE_URL . '/' . $id . '/edit';
    }

    /** @param array<string, list<string>> $errors */
    private function renderCreate(SectionFormDTO $form, array $errors): ViewResponse
    {
        return $this->render(__('Create Section'), $form, $errors, [
            'form_action'    => LibrarySectionRows::BASE_URL . '/new',
            'is_new'         => true,
            'kind_fixed'     => false,
            'holds_sections' => $form->holdsSections,
            'parents'        => $this->sectionTree->read()->parentsFor(null),
            'site_url'       => '',
            'facts'          => null,
        ]);
    }

    /** @param array<string, list<string>> $errors */
    private function renderEdit(LibraryCategory $section, SectionFormDTO $form, array $errors): ViewResponse
    {
        $id = (int) $section->getKey();
        $tree = $this->sectionTree->read();
        // The kind of a section is chosen while nothing is in it.
        $kindFixed = ! $tree->isEmpty($id);

        return $this->render(__('Edit Section'), $form, $errors, [
            'form_action'    => LibrarySectionRows::BASE_URL . '/' . $id . '/edit',
            'is_new'         => false,
            'kind_fixed'     => $kindFixed,
            'holds_sections' => $kindFixed ? (bool) $section->getAttribute('dir') : $form->holdsSections,
            'parents'        => $tree->parentsFor($id),
            'site_url'       => $tree->url($id),
            'facts'          => [
                'id'       => $id,
                'sections' => count($tree->descendants($id)),
                'articles' => $tree->articlesWithin($id, true),
            ],
        ]);
    }

    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed>        $data
     */
    private function render(string $title, SectionFormDTO $form, array $errors, array $data): ViewResponse
    {
        $this->navChain->add(__('Library'), ArticleListControls::PATH);
        $this->navChain->add(__('Sections'), SectionListController::URL);
        $this->navChain->add($title);

        return new ViewResponse('@library/admin/section-form.twig', $data + [
            'title'           => $title,
            'page_title'      => $title,
            'module_menu'     => [ArticleListControls::PATH => true],
            'fields'          => [
                'parent'      => $form->parentId,
                'title'       => $form->title,
                'description' => $form->description,
                'user_add'    => $form->openToMembers,
                'slug'        => $form->slug,
                'slug_linked' => $form->slugLinked,
            ],
            'meta'            => $form->meta,
            'limits'          => [
                'title'       => SaveSectionUseCase::MAX_TITLE,
                'description' => SaveSectionUseCase::MAX_DESCRIPTION,
                'slug'        => LibrarySlugService::MAX_LENGTH,
            ],
            'errors'          => $errors,
            'list_url'        => SectionListController::URL,
            'slug_url'        => LibrarySlugController::URL,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
