<?php

declare(strict_types=1);

namespace Johncms\Content\Html;

use Dom\Element;
use Dom\Node;
use Dom\Text;

/**
 * The text nodes of a parsed fragment that are prose: what the reader wrote, outside of the
 * elements a step leaves as they are (a block of code, a link, a quote).
 */
final class ProseTextNodes
{
    /**
     * Collected first, so a caller may replace the nodes it gets: replacing a node while walking
     * the live list of its parent would skip the node that moves into the freed place.
     *
     * @param list<string> $skipped Local names of the elements whose text is not looked into.
     * @return list<Text>
     */
    public static function of(Node $node, array $skipped): array
    {
        $found = [];
        foreach (iterator_to_array($node->childNodes, false) as $child) {
            if ($child instanceof Text) {
                $found[] = $child;
                continue;
            }

            if ($child instanceof Element && in_array($child->localName, $skipped, true)) {
                continue;
            }

            $found = array_merge($found, self::of($child, $skipped));
        }

        return $found;
    }
}
