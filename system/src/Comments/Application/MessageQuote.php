<?php

declare(strict_types=1);

namespace Johncms\Comments\Application;

use Johncms\Content\Html\HtmlFragment;

/**
 * The quote of a message in the answer to it: a blockquote that opens with the name of the author,
 * a link to the message. The script makes the same one in the editor (src/js/comments.ts).
 */
final readonly class MessageQuote
{
    public function __construct(private HtmlFragment $fragment)
    {
    }

    /**
     * The quote an editor opens with. The quotes the message holds are left out: under the name of
     * its author they would pass for their words.
     *
     * @param string $url The permanent address of the message, the one kindIn() is asked about.
     */
    public function of(string $authorName, string $url, string $html): string
    {
        $document = $this->fragment->parse($html);
        foreach ($document->body->querySelectorAll('blockquote') as $nested) {
            $nested->remove();
        }

        $link = $document->createElement('a');
        $link->setAttribute('href', $url);
        $link->textContent = $authorName;
        $opening = $document->createElement('p');
        $opening->append($link, ':');
        $document->body->prepend($opening);

        return '<blockquote>' . trim($this->fragment->serialize($document)) . '</blockquote><p></p>';
    }

    /**
     * @param string $html The text of the answer, as stored.
     * @param string $url  The permanent address of the message it answers.
     */
    public function kindIn(string $html, string $url): QuoteKind
    {
        if (stripos($html, '<blockquote') === false) {
            return QuoteKind::None;
        }

        // Most texts are settled without parsing them.
        if (str_contains($html, $url)) {
            foreach ($this->fragment->parse($html)->body->querySelectorAll('blockquote a[href]') as $link) {
                if ($link->getAttribute('href') === $url) {
                    return QuoteKind::Linked;
                }
            }
        }

        return QuoteKind::Unlinked;
    }
}
