<?php

declare(strict_types=1);

namespace Johncms\Seo;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The schema.org nodes of the page being served, printed by the layout as one JSON-LD graph.
 *
 * A controller adds what its page is about (a topic, an article, the site on the home page);
 * the layout adds nothing of its own, and the breadcrumbs carry their own RDFa markup. A node is
 * a plain array in the vocabulary of schema.org, without `@context`: the graph has one.
 */
final class StructuredData implements ResetInterface
{
    /** @var list<array<string, mixed>> */
    private array $nodes = [];

    /** @param array<string, mixed> $node */
    public function add(array $node): void
    {
        $this->nodes[] = $node;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->nodes;
    }

    /** Drops the nodes of the request that has been served, as a worker process serves the next. */
    public function reset(): void
    {
        $this->nodes = [];
    }
}
