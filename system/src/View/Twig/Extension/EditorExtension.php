<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Extension;

use Johncms\View\Twig\Runtime\EditorRuntime;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the editor of the public forms is set up with. Lazy through the runtime, so a page
 * without an editor builds nothing of it.
 */
final class EditorExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('smilies_picker_url', [EditorRuntime::class, 'smiliesPickerUrl']),
        ];
    }
}
