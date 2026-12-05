<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Runtime;

use Johncms\Smilies\VisitorSmilies;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class EditorRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private VisitorSmilies $smilies,
    ) {
    }

    /** Where the editor asks for the smilies, with the version of the list of the visitor. */
    public function smiliesPickerUrl(): string
    {
        return $this->smilies->url();
    }
}
