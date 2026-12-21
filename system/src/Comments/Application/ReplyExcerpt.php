<?php

declare(strict_types=1);

namespace Johncms\Comments\Application;

use Johncms\Smilies\SmiliesRendererInterface;
use Twig\Markup;

/**
 * The first words of a message as the answer to it recalls them, on one line and with the smilies
 * drawn: markup by contract. The page keeps the smilies within the height of the line.
 */
final readonly class ReplyExcerpt
{
    public function __construct(
        private CommentExcerpt $excerpt,
        private SmiliesRendererInterface $smilies,
    ) {
    }

    /**
     * @param bool $adminSmilies Whether the smilies reserved for the staff render, as in the message itself.
     * @return ?Markup Null when the message holds no words of its own.
     */
    public function of(string $html, bool $adminSmilies): ?Markup
    {
        // Cut before the smilies are drawn, so that the cut never falls within a picture.
        $text = $this->excerpt->of($html);

        return $text === '' ? null : new Markup($this->smilies->render(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), $adminSmilies), 'UTF-8');
    }
}
