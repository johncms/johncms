<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Domain\Models\LibraryCategory;
use Johncms\NavChain;
use Johncms\Validator\Rules\NotEmpty;
use Johncms\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateSectionController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private LibrarySlugService $slugService,
        private LibraryCategoryPathService $categoryPathService,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryMessages $messages,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse|ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Create Section'),
                    'type'          => 'alert-danger',
                    'message'       => __('Access denied'),
                    'back_url'      => '/library/',
                    'back_url_name' => __('Library'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        // A section is created at the top of the library or in a section of sections.
        $parentId = max(0, $request->queryInt('id'));
        $tree = $this->sectionTree->read();
        if ($parentId > 0 && ($tree->get($parentId)['dir'] ?? false) === false) {
            throw new PageNotFoundException();
        }
        $parentUrl = $parentId > 0 ? $tree->url($parentId) : '/library/';

        $this->navChain->add(__('Library'), '/library/');
        if ($parentId > 0) {
            $this->navChain->add($tree->pathName($parentId), $parentUrl);
        }
        $this->navChain->add(__('Create Section'));

        $values = [
            'name'        => trim($request->body('name')),
            'description' => trim($request->body('description')),
            'dir'         => $request->bodyInt('dir') === 1,
            'user_add'    => $request->hasBody('user_add'),
            'parent'      => $parentId,
        ];
        $errors = [];

        if ($request->isPost()) {
            $result = $this->validator->validate(['name' => $values['name']], ['name' => [new NotEmpty(__('You have not entered the name'))]]);
            if ($result->isValid()) {
                $name = mb_substr($values['name'], 0, 100);
                $section = LibraryCategory::query()->create([
                    'parent'      => $parentId,
                    'name'        => $name,
                    'slug'        => $this->slugService->generateCategorySlug($name, $parentId),
                    'description' => $values['description'],
                    'dir'         => $values['dir'] ? 1 : 0,
                    'user_add'    => ! $values['dir'] && $values['user_add'] ? 1 : 0,
                    'pos'         => (int) LibraryCategory::query()->where('parent', $parentId)->max('pos') + 1,
                ]);
                $this->messages->add(__('Section "%s" has been created.', $name));

                return new RedirectResponse($this->categoryPathService->getCategoryUrl($section));
            }
            $errors = $result->getErrors();
        }

        return new ViewResponse('@library/public/section-form.twig', [
            'title'       => __('Create Section'),
            'page_title'  => __('Create Section'),
            'action_url'  => '/library/section/create' . ($parentId > 0 ? '?id=' . $parentId : ''),
            'cancel_url'  => $parentUrl,
            'values'      => $values,
            'errors'      => $errors,
            'kind_fixed'  => false,
            'parents'     => [],
        ]);
    }
}
