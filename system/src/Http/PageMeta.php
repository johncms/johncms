<?php

declare(strict_types=1);

namespace Johncms\Http;

/**
 * The title and the meta description of a page, both naming the page from the second one onward.
 *
 * A page without a description of its own gets none: a description that repeats the title says
 * nothing a search engine does not already have, and without one it builds the snippet from the
 * text of the page. A description that comes out the same as the title — a template of meta tags
 * filled in with a name alone — is dropped the same way.
 */
final readonly class PageMeta
{
    public string $title;
    public string $description;

    public function __construct(
        string $title,
        int $page,
        string $description = '',
    ) {
        $suffix = $page > 1
            ? ' — ' . d__('system', 'Page') . ' ' . $page
            : '';

        $description = trim($description);
        if ($description === trim($title)) {
            $description = '';
        }

        $this->title       = $title . $suffix;
        $this->description = $description !== '' ? $description . $suffix : '';
    }
}
