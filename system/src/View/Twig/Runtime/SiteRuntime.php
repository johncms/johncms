<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Runtime;

use Johncms\Ads;
use Johncms\Counters;
use Johncms\Modules\ModuleRegistry;
use Johncms\NavChain;
use Johncms\Notifications\SystemNotifications;
use Twig\Extension\RuntimeExtensionInterface;
use Twig\Markup;

/**
 * The facts the chrome of a page is built from: the navigation chain, the sidebar counters, the
 * notifications, the advertisement blocks and the analytics snippets.
 *
 * They used to be fetched by the layout itself, through di() and the container — four services
 * and a handful of queries on every page, whether the layout printed them or not. Here they are
 * behind a runtime, so a page that renders no sidebar runs no counter query.
 */
final class SiteRuntime implements RuntimeExtensionInterface
{
    /** @var array<string, array<Markup>>|null */
    private ?array $ads = null;

    public function __construct(
        private readonly Counters $counters,
        private readonly Ads $adsService,
        private readonly NavChain $navChain,
        private readonly SystemNotifications $systemNotifications,
        private readonly ModuleRegistry $modules,
    ) {
    }

    /**
     * @return array<array{name?: string, url?: string, active?: bool}>
     */
    public function breadcrumbs(): array
    {
        return $this->navChain->getAll();
    }

    /**
     * What waits for the visitor, by key, with the sum of it under "all".
     *
     * @return array<string, int>
     */
    public function notifications(): array
    {
        return $this->systemNotifications->counters();
    }

    /**
     * Visitors online, as "users / guests".
     */
    public function online(): string
    {
        return $this->counters->online();
    }

    /**
     * Whether the module is switched on, by its key ("johncms/online"): a layout leads to the
     * pages of a module only while there is something at the address.
     */
    public function moduleEnabled(string $key): bool
    {
        return isset($this->modules->enabled()[$key]);
    }

    /**
     * The blocks of one advertisement place. Their content is HTML written by an administrator,
     * so it is handed over as markup.
     *
     * @return array<Markup>
     */
    public function ads(string $place): array
    {
        if ($this->ads === null) {
            $this->ads = array_map(
                static fn (array $blocks): array => array_map(
                    static fn (string $block): Markup => new Markup($block, 'UTF-8'),
                    $blocks
                ),
                $this->adsService->getAds()
            );
        }

        return $this->ads[$place] ?? [];
    }

    /**
     * The snippets of the enabled analytics systems — external scripts and counter images.
     *
     * @return array<Markup>
     */
    public function analytics(): array
    {
        return array_map(
            static fn (string $counter): Markup => new Markup($counter, 'UTF-8'),
            $this->counters->counters()
        );
    }
}
