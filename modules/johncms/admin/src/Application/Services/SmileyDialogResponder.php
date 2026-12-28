<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Services;

use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;

/**
 * A dialog of the smilies: the modal of the panel asks for the dialog alone, a plain visit gets it
 * on a page of its own.
 */
final readonly class SmileyDialogResponder
{
    public function __construct(private NavChain $navChain)
    {
    }

    /** @param array<string, mixed> $data What the template is given; its title heads the page. */
    public function respond(bool $asDialog, string $template, array $data): ViewResponse
    {
        if ($asDialog) {
            return new ViewResponse($template, $data);
        }

        $this->navChain->add(__('Smilies'), '/admin/emoticons');
        $this->navChain->add($data['title']);

        return new ViewResponse('@admin/smiley-dialog-page.twig', [
            'title'    => $data['title'],
            'sys_menu' => ['emoticons' => true],
            'dialog'   => $template,
            'data'     => $data,
        ]);
    }
}
