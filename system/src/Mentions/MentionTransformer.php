<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Dom\HTMLDocument;
use Dom\Node;
use Johncms\Auth\CurrentUser;
use Johncms\Content\ContentContext;
use Johncms\Content\Html\ProseTextNodes;
use Johncms\Content\Transformer\ContentTransformerInterface;
use Johncms\Modules\ModuleRegistry;

/**
 * Shows a mention as a link to the profile, its text as the author wrote it.
 *
 * The link names the login, not the account: /profile/@login finds the account when it is
 * followed. So a page of posts costs no query however many people they mention, and a login
 * nobody holds leads to "not found" rather than to a wrong profile.
 *
 * A guest — a search engine among them — gets the mention marked but not linked: the profiles
 * are closed to guests, and a crawler has no business walking the logins of the members. So does
 * everybody while the module of the profiles is switched off.
 */
final readonly class MentionTransformer implements ContentTransformerInterface
{
    /** A mention inside a link or a block of code is left as it was typed. */
    private const array SKIPPED = ['a', 'code', 'pre', 'script', 'style', 'textarea'];

    public function __construct(
        private CurrentUser $currentUser,
        private ModuleRegistry $modules,
    ) {
    }

    public function priority(): int
    {
        return 0;
    }

    public function transform(HTMLDocument $document, ContentContext $context): void
    {
        $linked = null;
        foreach (ProseTextNodes::of($document, self::SKIPPED) as $text) {
            $value = $text->textContent;
            if (! str_contains($value, '@')) {
                continue;
            }

            // Asked once, and only of a text with a mention: most texts never need the visitor.
            $linked ??= ! $this->currentUser->isGuest() && $this->modules->isEnabled('johncms/profile');
            $nodes = $this->split($document, $value, $linked);
            if ($nodes !== null) {
                $text->replaceWith(...$nodes);
            }
        }
    }

    /**
     * The text cut into its plain pieces and the links of its mentions; null when it has none.
     *
     * @return list<Node>|null
     */
    private function split(HTMLDocument $document, string $value, bool $linked): ?array
    {
        if (preg_match_all(MentionParser::PATTERN, $value, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return null;
        }

        $nodes = [];
        $position = 0;
        foreach ($matches[0] as $index => [$mention, $offset]) {
            if ($offset > $position) {
                $nodes[] = $document->createTextNode(substr($value, $position, $offset - $position));
            }

            $element = $document->createElement($linked ? 'a' : 'span');
            $element->setAttribute('class', 'site-mention');
            if ($linked) {
                $element->setAttribute('href', '/profile/@' . strtolower($matches[1][$index][0]));
            }
            $element->append($document->createTextNode($mention));
            $nodes[] = $element;
            $position = $offset + strlen($mention);
        }

        if ($position < strlen($value)) {
            $nodes[] = $document->createTextNode(substr($value, $position));
        }

        return $nodes;
    }
}
