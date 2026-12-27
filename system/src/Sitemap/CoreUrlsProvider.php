<?php

declare(strict_types=1);

namespace Johncms\Sitemap;

use Johncms\Modules\ModuleRegistry;

/** The home page and the front pages of the sections, those of the modules switched on. */
final readonly class CoreUrlsProvider
{
    /** The front page of a section and the module that answers at it. */
    private const array SECTIONS = [
        '/news/'      => 'johncms/news',
        '/forum/'     => 'johncms/forum',
        '/community/' => 'johncms/community',
        '/guestbook/' => 'johncms/guestbook',
        '/downloads/' => 'johncms/downloads',
        '/library/'   => 'johncms/library',
        '/help/'      => 'johncms/help',
        '/online/'    => 'johncms/online',
    ];

    public function __construct(private ModuleRegistry $modules)
    {
    }

    /**
     * @return iterable<SitemapUrlEntry>
     */
    public function getEntries(string $homeUrl): iterable
    {
        yield new SitemapUrlEntry($homeUrl . '/');

        foreach (self::SECTIONS as $path => $module) {
            if ($this->modules->isEnabled($module)) {
                yield new SitemapUrlEntry($homeUrl . $path);
            }
        }
    }
}
