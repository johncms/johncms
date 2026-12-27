<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Mail\Application\UseCases\GetAttachedFilesUseCase;
use Johncms\Modules\ModuleRegistry;
use Johncms\NavChain;

final readonly class FilesController
{
    public function __construct(
        private NavChain $navChain,
        private GetAttachedFilesUseCase $getAttachedFilesUseCase,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private ModuleRegistry $modules,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $pagination = $this->paginationFactory->create($this->getAttachedFilesUseCase->count());
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        if ($this->modules->isEnabled('johncms/profile')) {
            $this->navChain->add(__('My Account'), '/profile/account');
        }
        $this->navChain->add(__('Messages'), '/mail');
        $this->navChain->add(__('Files'));
        $meta = new PageMeta(__('Files'), $pagination->getCurrentPage());

        return new ViewResponse('@mail/public/files.twig', [
            'title'       => $meta->title,
            'description' => $meta->description,
            'items'       => $this->getAttachedFilesUseCase->getPage($pagination->getPerPage(), $pagination->getOffset()),
            'total'       => $pagination->getTotal(),
            'pagination'  => $pagination->render(),
        ]);
    }
}
