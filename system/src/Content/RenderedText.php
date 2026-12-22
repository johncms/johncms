<?php

declare(strict_types=1);

namespace Johncms\Content;

use Johncms\Content\Html\HtmlFragment;
use Stringable;

/**
 * The whole text of a message already rendered for the page, as plain text with its lines kept.
 *
 * Unlike DescriptionExcerpt it leaves out only what the author did not write: the message quoted
 * and the players. The code and the links stay. The markup is taken as rendered, so the text is
 * not cleaned a second time.
 */
final readonly class RenderedText
{
    private const string DROPPED = 'blockquote, oembed, iframe, video, audio, object, embed, script, style';

    /** Elements that end a line. */
    private const string BLOCKS = 'p, li, h1, h2, h3, h4, h5, h6, br, pre, figcaption, tr, div';

    private const string CELLS = 'td, th';

    public function __construct(private HtmlFragment $fragment)
    {
    }

    public function of(string|Stringable $rendered): string
    {
        $html = trim((string) $rendered);
        if ($html === '') {
            return '';
        }

        $body = $this->fragment->parse($html)->body;
        foreach ($body->querySelectorAll(self::DROPPED) as $element) {
            $element->remove();
        }
        foreach ($body->querySelectorAll(self::BLOCKS) as $block) {
            $block->after("\n");
        }
        foreach ($body->querySelectorAll(self::CELLS) as $cell) {
            $cell->after(' ');
        }

        $text = (string) preg_replace('/[^\S\n]+/u', ' ', $body->textContent ?? '');

        return trim((string) preg_replace('/ ?\n\s*/u', "\n", $text));
    }
}
