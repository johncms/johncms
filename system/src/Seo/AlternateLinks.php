<?php

declare(strict_types=1);

namespace Johncms\Seo;

use Symfony\Contracts\Service\ResetInterface;

/**
 * The translations of the page being served, each at an address of its own: the layout prints
 * them as `<link rel="alternate" hreflang>` for a search engine, and the language menu leads to
 * them instead of switching the language of the address the visitor is on.
 *
 * A page names them only when its text is translated, not just the interface around it, and only
 * when each translation is a page of its own (see Route::LOCALE_PARAMETER). Every one of them names
 * the same set, itself included: a search engine trusts a pair only when both sides confirm it.
 */
final class AlternateLinks implements ResetInterface
{
    /** The hreflang of the page for a visitor whose language none of the others is. */
    public const string DEFAULT = 'x-default';

    /** @var array<string, string> */
    private array $links = [];

    /**
     * @param string $language A language of the site (`uk`, `zh-Hant`) or DEFAULT.
     * @param string $url      The absolute address of the page in that language.
     */
    public function add(string $language, string $url): void
    {
        $this->links[$language] = $url;
    }

    /**
     * @return array<string, string> The address of the page by language, DEFAULT included.
     */
    public function all(): array
    {
        return $this->links;
    }

    /** The address of the page in this language; null when the page has no translation into it. */
    public function urlOf(string $language): ?string
    {
        return $language === self::DEFAULT ? null : ($this->links[$language] ?? null);
    }

    /** Drops the links of the request that has been served, as a worker process serves the next. */
    public function reset(): void
    {
        $this->links = [];
    }
}
