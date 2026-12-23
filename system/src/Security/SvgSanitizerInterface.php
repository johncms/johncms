<?php

declare(strict_types=1);

namespace Johncms\Security;

/**
 * Makes an uploaded SVG safe to serve from the address of the site.
 *
 * An SVG is a document rather than a picture: opened on its own, it runs the scripts it carries
 * with the cookies of the site.
 */
interface SvgSanitizerInterface
{
    /**
     * The drawing alone: no scripts, no event handlers, nothing loaded from another address.
     *
     * @return string|null Null when the text is not an SVG or nothing of it is left.
     */
    public function sanitize(string $svg): ?string;
}
