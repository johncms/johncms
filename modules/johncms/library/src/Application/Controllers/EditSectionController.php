<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTree;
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

final readonly class EditSectionController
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

    public function __invoke(Request $request, int $id): RedirectResponse|ViewResponse
    {
        if (! $this->accessChecker->allows(LibraryPermissions::MODERATE)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'   => __('Edit Section'),
                    'type'    => 'alert-danger',
                    'message' => __('Access forbidden'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $section = LibraryCategory::query()->find($id) ?? throw new PageNotFoundException();
        $tree = $this->sectionTree->read();
        $sectionUrl = $tree->url($id);

        $this->navChain->add(__('Library'), '/library/');
        $this->navChain->add($tree->pathName($id), $sectionUrl);
        $this->navChain->add(__('Edit Section'));

        // The kind of a section is chosen while nothing is in it.
        $kindFixed = ! $tree->isEmpty($id);
        $parents = $this->parents($tree, $id);
        $values = $request->isPost() ? [
            'name'        => trim($request->body('name')),
            'description' => trim($request->body('description')),
            'dir'         => $kindFixed ? (bool) $section->dir : $request->bodyInt('dir') === 1,
            'user_add'    => $request->hasBody('user_add'),
            'parent'      => $request->bodyInt('parent'),
        ] : [
            'name'        => (string) $section->name,
            'description' => (string) $section->description,
            'dir'         => (bool) $section->dir,
            'user_add'    => (bool) $section->user_add,
            'parent'      => (int) $section->parent,
        ];
        $errors = [];

        if ($request->isPost()) {
            $result = $this->validator->validate(
                [
                    'name'   => $values['name'],
                    'parent' => in_array($values['parent'], array_column($parents, 'id'), true) ? (string) $values['parent'] : '',
                ],
                [
                    'name'   => [new NotEmpty(__('You have not entered the name'))],
                    'parent' => [new NotEmpty(__('Choose a section of sections'))],
                ]
            );
            if ($result->isValid()) {
                $this->save($section, $values);
                $this->messages->add(__('Changes saved successfully.'));

                return new RedirectResponse($this->categoryPathService->getCategoryUrl($section->refresh()));
            }
            $errors = $result->getErrors();
        }

        return new ViewResponse('@library/public/section-form.twig', [
            'title'      => __('Edit Section'),
            'page_title' => __('Edit Section'),
            'action_url' => '/library/section/' . $id . '/edit',
            'cancel_url' => $sectionUrl,
            'values'     => $values,
            'errors'     => $errors,
            'kind_fixed' => $kindFixed,
            'parents'    => $parents,
        ]);
    }

    /** @param array{name: string, description: string, dir: bool, user_add: bool, parent: int} $values */
    private function save(LibraryCategory $section, array $values): void
    {
        $name = mb_substr($values['name'], 0, 100);
        $fields = [
            'name'        => $name,
            'description' => $values['description'],
            'dir'         => $values['dir'] ? 1 : 0,
            'user_add'    => ! $values['dir'] && $values['user_add'] ? 1 : 0,
            'parent'      => $values['parent'],
        ];
        if ($name !== $section->name || $values['parent'] !== (int) $section->parent) {
            $fields['slug'] = $this->slugService->generateCategorySlug($name, $values['parent'], (int) $section->getKey());
        }
        if ($values['parent'] !== (int) $section->parent) {
            $fields['pos'] = (int) LibraryCategory::query()->where('parent', $values['parent'])->max('pos') + 1;
        }

        $section->update($fields);
    }

    /**
     * Where the section may be put: the top of the library or a section of sections, neither the
     * section itself nor one under it.
     *
     * @return list<array{id: int, name: string}>
     */
    private function parents(LibrarySectionTree $tree, int $id): array
    {
        $excluded = [$id, ...$tree->descendants($id)];
        $parents = [];
        foreach ($tree->all() as $candidate) {
            if ($candidate['dir'] && ! in_array($candidate['id'], $excluded, true)) {
                $parents[] = ['id' => $candidate['id'], 'name' => $tree->pathName($candidate['id'])];
            }
        }
        usort($parents, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return [['id' => 0, 'name' => __('Top level of the library')], ...$parents];
    }
}
