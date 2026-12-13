<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\NavChain;

/**
 * The downloads in the panel. Its screens move here from the pages of the catalog one by one;
 * until then this page counts what waits for the staff and leads to it.
 */
final readonly class DownloadsDashboardController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadFileRepositoryInterface $files,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        $title = __('Downloads');
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/index.twig', [
            'title'          => $title,
            'page_title'     => $title,
            'module_menu'    => ['/admin/downloads' => true],
            'new_files'      => $this->files->countNewFiles(),
            'awaiting'       => $this->files->countAwaitingModeration(),
            'catalog_url'    => '/downloads/',
            'new_files_url'  => '/downloads/new/',
            'moderation_url' => '/downloads/moderation',
        ]);
    }
}
