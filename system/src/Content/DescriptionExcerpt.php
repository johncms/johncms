<?php

declare(strict_types=1);

namespace Johncms\Content;

use Johncms\Content\Html\HtmlFragment;
use Johncms\Security\HtmlSanitizerInterface;

/**
 * The start of a text a user wrote, as plain words on one line: the meta description of a page
 * that shows it (a topic of the forum, an article of the library).
 *
 * Only what the author wrote in words is kept. Code, quotes, embedded video and links say
 * nothing in a search snippet, and a text made of nothing else gives an empty string, so that
 * the caller can fall back on something else, the name of the page for one.
 *
 * Old texts are plain text with line breaks and BBCode left over from earlier versions; their
 * code and video blocks are dropped the same way.
 */
final readonly class DescriptionExcerpt
{
    public const int LENGTH = 160;

    /** Elements whose content is not words of the author. */
    private const string DROPPED = 'pre, code, blockquote, oembed, iframe, video, audio, object, embed, script, style, small';

    /** Elements that end a run of words: their text is followed by a space. */
    private const string BLOCKS = 'p, li, h1, h2, h3, h4, h5, h6, br, figcaption, td, th, div';

    /** BBCode of the old versions whose content is code or a player. */
    private const string BBCODE_BLOCKS = '~\[(php|code|html|css|js|sql|youtube|video)(?:=[^\]]*)?\].*?\[/\1\]~isu';

    /** Any other tag of the old BBCode, the content of which stays. */
    private const string BBCODE_TAGS = '~\[/?(?:b|i|u|s|c|url|img|color|size|quote|spoiler|small|left|center|right)(?:=[^\]]*)?\]~iu';

    private const string LINKS = '~(?:https?://|www\.)\S+~iu';

    public function __construct(
        private HtmlSanitizerInterface $sanitizer,
        private HtmlFragment $fragment,
    ) {
    }

    public function of(string $html, int $length = self::LENGTH): string
    {
        $clean = $this->sanitizer->sanitize($html);
        if (trim($clean) === '') {
            return '';
        }

        $document = $this->fragment->parse($clean);
        foreach ($document->body->querySelectorAll(self::DROPPED) as $element) {
            $element->remove();
        }
        foreach ($document->body->querySelectorAll(self::BLOCKS) as $block) {
            $block->after(' ');
        }

        $text = $document->body->textContent ?? '';
        $text = (string) preg_replace(self::BBCODE_BLOCKS, ' ', $text);
        $text = (string) preg_replace(self::BBCODE_TAGS, '', $text);
        $text = (string) preg_replace(self::LINKS, ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $this->shorten($text, $length);
    }

    /** Cuts at the last space before the limit, so that the description does not end in half a word. */
    private function shorten(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        // One character is left for the ellipsis. The cut ends inside a word unless a space follows it.
        $cut = mb_substr($text, 0, $length - 1);
        $space = mb_strrpos($cut, ' ');
        if (mb_substr($text, $length - 1, 1) !== ' ' && $space !== false && $space > $length / 2) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, " \t,.;:—-") . '…';
    }
}
