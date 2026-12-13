<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;

/**
 * A dialog of the downloads in the panel: the modal of the layout asks for the dialog alone, a
 * plain visit gets it on a page of its own (admin/dialog-page.twig).
 */
final readonly class AdminDialogResponder
{
    public function __construct(
        private NavChain $navChain,
    ) {
    }

    /**
     * @param bool                  $asDialog Whether the modal asked for it (an XHR request).
     * @param array<string, mixed>  $data     What the template is given; its title heads the page.
     * @param array<string, string> $crumbs   Title => address of the pages above the dialog.
     */
    public function respond(bool $asDialog, string $template, array $data, array $crumbs): ViewResponse
    {
        if ($asDialog) {
            return new ViewResponse($template, $data);
        }

        $this->navChain->add(__('Downloads'), '/admin/downloads');
        foreach ($crumbs as $title => $url) {
            $this->navChain->add($title, $url);
        }
        $this->navChain->add($data['title']);

        return new ViewResponse('@downloads/admin/dialog-page.twig', [
            // The dialog carries the heading itself.
            'title'       => $data['title'],
            'module_menu' => ['/admin/downloads' => true],
            'dialog'      => $template,
            'data'        => $data,
        ]);
    }
}
