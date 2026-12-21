<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\View;

use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Articles\ArticleListControls;
use Johncms\NavChain;

/**
 * A dialog of the library in the panel: the modal of the layout asks for the dialog alone, a plain
 * visit gets it on a page of its own (admin/dialog-page.twig).
 */
final readonly class LibraryDialogResponder
{
    public function __construct(
        private NavChain $navChain,
    ) {
    }

    /**
     * @param bool                 $asDialog Whether the modal asked for it (an XHR request).
     * @param array<string, mixed> $data     What the template is given; its title heads the page.
     */
    public function respond(bool $asDialog, string $template, array $data): ViewResponse
    {
        if ($asDialog) {
            return new ViewResponse($template, $data);
        }

        $this->navChain->add(__('Library'), ArticleListControls::PATH);
        $this->navChain->add($data['title']);

        return new ViewResponse('@library/admin/dialog-page.twig', [
            // The dialog carries the heading itself.
            'title'       => $data['title'],
            'module_menu' => [ArticleListControls::PATH => true],
            'dialog'      => $template,
            'data'        => $data,
        ]);
    }
}
