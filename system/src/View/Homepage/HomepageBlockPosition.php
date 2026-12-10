<?php

declare(strict_types=1);

namespace Johncms\View\Homepage;

/**
 * Where on the home page a block goes.
 */
enum HomepageBlockPosition
{
    /**
     * Full-width sections opening the page, in place of its greeting. The page then spans the whole
     * width of the content area, and the first of these sections carries the heading of the page.
     */
    case Hero;
    case Content;
    case Bottom;
}
