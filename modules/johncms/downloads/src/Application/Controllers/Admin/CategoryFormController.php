<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\CategoryFormDTO;
use Johncms\Modules\Downloads\Application\Exceptions\CategoryFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryTreeRowMapper;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\DownloadCategoryPathService;
use Johncms\Modules\Downloads\Application\Services\DownloadsAdminTabs;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\UseCases\SaveDownloadCategoryUseCase;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;
use Johncms\NavChain;

/**
 * A category of the downloads in the panel: a new one in the folder of its parent, or a saved one.
 * Who may upload into it and what is offered only to whoever may decide it.
 */
final readonly class CategoryFormController
{
    private const string LIST_URL = DownloadsAdminTabs::SECTIONS_URL;

    private const string SLUG_URL = '/admin/downloads/slug';

    public function __construct(
        private NavChain $navChain,
        private AccessCheckerInterface $accessChecker,
        private DownloadCategoryRepositoryInterface $categories,
        private SaveDownloadCategoryUseCase $saveCategory,
        private CategoryTreeRowMapper $mapper,
        private DownloadCategoryPathService $paths,
        private Session $session,
    ) {
    }

    public function create(Request $request): ViewResponse
    {
        return $this->renderCreate(new CategoryFormDTO(parentId: $request->queryInt('parent'), title: ''), []);
    }

    public function store(Request $request): ViewResponse
    {
        $form = $this->fromRequest($request, $request->bodyInt('parent'), linkedByDefault: true);

        try {
            $category = $this->saveCategory->create($form, $this->maySetRules());
        } catch (CategoryFormException $e) {
            return $this->renderCreate($form, $e->errors);
        }

        $this->session->flash('success_message', __('The Folder is created'));
        redirect($this->afterSave($request, $category->id));
    }

    public function edit(int $id): ViewResponse
    {
        $category = $this->category($id);

        return $this->renderEdit($category, new CategoryFormDTO(
            parentId: (int) $category->refid,
            title: $category->rus_name,
            folder: $category->name,
            description: (string) $category->desc,
            uploadsAllowed: (bool) $category->field,
            extensions: (string) $category->text,
            slug: (string) $category->slug,
            // A saved section keeps its address when it is renamed.
            slugLinked: false,
            meta: $category->metaTags(),
        ), []);
    }

    public function update(Request $request, int $id): ViewResponse
    {
        $category = $this->category($id);
        $form = $this->fromRequest($request, (int) $category->refid, linkedByDefault: false);

        try {
            $this->saveCategory->update($category, $form, $this->maySetRules());
        } catch (CategoryFormException $e) {
            return $this->renderEdit($category, $form, $e->errors);
        }

        $this->session->flash('success_message', __('The section was saved'));
        redirect($this->afterSave($request, $category->id));
    }

    private function category(int $id): DownloadCategory
    {
        return $this->categories->findById($id) ?? pageNotFound('@admin/pages/errors/404.twig');
    }

    private function maySetRules(): bool
    {
        return $this->accessChecker->allows(DownloadsPermissions::UPLOAD_RULES_MANAGE);
    }

    private function fromRequest(Request $request, int $parentId, bool $linkedByDefault): CategoryFormDTO
    {
        return new CategoryFormDTO(
            parentId: $parentId,
            title: $request->body('title'),
            folder: $request->body('folder'),
            description: $request->body('description'),
            uploadsAllowed: $request->hasBody('uploads_allowed'),
            extensions: $request->body('extensions'),
            slug: $request->body('slug'),
            slugLinked: $request->hasBody('slug_binding_present') ? $request->hasBody('slug_linked') : $linkedByDefault,
            meta: new MetaTags($request->body('meta_title'), $request->body('meta_description')),
        );
    }

    private function afterSave(Request $request, int $categoryId): string
    {
        return $request->hasBody('close') ? self::LIST_URL : '/admin/downloads/categories/' . $categoryId . '/edit';
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function renderCreate(CategoryFormDTO $form, array $errors): ViewResponse
    {
        $title = __('Add section');
        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Sections'), self::LIST_URL);
        $this->navChain->add($title);

        return $this->render($title, $form, $errors, [
            'form_action' => '/admin/downloads/categories/new',
            'is_new'      => true,
            'parents'     => $this->mapper->parentOptions($this->categories->tree()),
            'site_url'    => '',
            'facts'       => null,
        ]);
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function renderEdit(DownloadCategory $category, CategoryFormDTO $form, array $errors): ViewResponse
    {
        $this->navChain->add(__('Downloads'), '/admin/downloads');
        $this->navChain->add(__('Sections'), self::LIST_URL);
        $this->navChain->add($category->rus_name);

        return $this->render(__('Edit Folder'), $form, $errors, [
            'form_action' => '/admin/downloads/categories/' . $category->id . '/edit',
            'is_new'      => false,
            'parents'     => [],
            'site_url'    => $this->paths->getCategoryUrl($category),
            'facts'       => [
                'id'            => $category->id,
                'directory'     => $category->dir,
                'subcategories' => $this->categories->countChildren($category->id),
                'files'         => $this->categories->countFiles($category->id),
            ],
        ]);
    }

    /**
     * @param array<string, list<string>> $errors
     * @param array<string, mixed>        $data
     */
    private function render(string $title, CategoryFormDTO $form, array $errors, array $data): ViewResponse
    {
        return new ViewResponse('@downloads/admin/category-form.twig', $data + [
            'title'           => $title,
            'page_title'      => $title,
            'module_menu'     => ['/admin/downloads' => true],
            'fields'          => [
                'parent'          => $form->parentId,
                'title'           => $form->title,
                'folder'          => $form->folder,
                'description'     => $form->description,
                'uploads_allowed' => $form->uploadsAllowed,
                'extensions'      => $form->extensions,
                'slug'            => $form->slug,
                'slug_linked'     => $form->slugLinked,
            ],
            'meta'            => $form->meta,
            'errors'          => $errors,
            'can_set_rules'   => $this->maySetRules(),
            'extensions'      => CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS),
            'list_url'        => self::LIST_URL,
            'slug_url'        => self::SLUG_URL,
            'success_message' => (string) $this->session->getFlash('success_message'),
        ]);
    }
}
