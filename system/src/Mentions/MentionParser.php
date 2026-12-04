<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Johncms\Content\Html\HtmlFragment;
use Johncms\Content\Html\ProseTextNodes;

/**
 * Finds who a text mentions: "@login", where the login is users.name_lat.
 *
 * A login is Latin letters, digits and underscores, so it is told from the text around it
 * without a list of the accounts. What stands glued to a word (an address, user@mail.ru) is not
 * a mention, and neither is what the author quoted, linked or showed as code: quoting a post
 * would otherwise call everybody it mentioned once more.
 */
final readonly class MentionParser
{
    /** A mention in plain text; the first group is the login as written. */
    public const string PATTERN = '/(?<![\p{L}\p{N}_@.+\-])@([a-z0-9_]{2,100})(?![a-z0-9_])/iu';

    private const array SKIPPED = ['a', 'blockquote', 'code', 'pre', 'script', 'style', 'textarea'];

    public function __construct(private HtmlFragment $fragment)
    {
    }

    /**
     * The logins the text mentions, each once and lowercased, in the order they appear.
     *
     * @return list<string>
     */
    public function logins(string $html): array
    {
        if (! str_contains($html, '@')) {
            return [];
        }

        $logins = [];
        foreach (ProseTextNodes::of($this->fragment->parse($html), self::SKIPPED) as $text) {
            if (preg_match_all(self::PATTERN, $text->textContent, $matches) > 0) {
                foreach ($matches[1] as $login) {
                    $logins[strtolower($login)] = true;
                }
            }
        }

        return array_keys($logins);
    }
}
