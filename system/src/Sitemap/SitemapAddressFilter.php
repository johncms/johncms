<?php

declare(strict_types=1);

namespace Johncms\Sitemap;

/**
 * Applies the addresses of the administrator to one generation: drops the excluded ones, whichever
 * module lists them, and gives the additional ones that no module has listed. An address named in
 * both lists stays, so a section can be left out but for one page of it.
 */
final class SitemapAddressFilter
{
    /** @var array<string, true> */
    private array $excluded = [];

    /** @var list<string> Regular expressions of the excluded addresses with `*`. */
    private array $excludedPatterns = [];

    /** @var array<string, string> The additional addresses not met yet, by the key they compare by. */
    private array $remaining = [];

    /** @var array<string, true> */
    private array $additional = [];

    /**
     * @param list<string> $excluded
     * @param list<string> $additional
     */
    public function __construct(private readonly string $homeUrl, array $excluded, array $additional)
    {
        foreach ($excluded as $address) {
            $url = $this->url($address);
            if (str_contains($url, '*')) {
                $this->excludedPatterns[] = '~^' . str_replace('\*', '.*', preg_quote($url, '~')) . '$~s';
            } else {
                $this->excluded[$this->key($url)] = true;
            }
        }

        foreach ($additional as $address) {
            $url = $this->url($address);
            $this->additional[$this->key($url)] = true;
            $this->remaining[$this->key($url)] ??= $url;
        }
    }

    /**
     * @param iterable<SitemapUrlEntry> $entries
     *
     * @return iterable<SitemapUrlEntry>
     */
    public function filter(iterable $entries): iterable
    {
        foreach ($entries as $entry) {
            $url = $this->encode($entry->loc);
            $key = $this->key($url);

            if (isset($this->additional[$key])) {
                unset($this->remaining[$key]);
            } elseif ($this->isExcluded($url, $key)) {
                continue;
            }

            yield $entry;
        }
    }

    /**
     * The additional addresses the filtered entries did not hold: read it after all of them.
     *
     * @return iterable<SitemapUrlEntry>
     */
    public function remaining(): iterable
    {
        foreach ($this->remaining as $url) {
            yield new SitemapUrlEntry($url);
        }
    }

    private function isExcluded(string $url, string $key): bool
    {
        return isset($this->excluded[$key])
            || array_any($this->excludedPatterns, static fn (string $pattern): bool => preg_match($pattern, $url) === 1);
    }

    private function url(string $address): string
    {
        return $this->encode(str_starts_with($address, '/') ? $this->homeUrl . $address : $address);
    }

    /** The slash at the end does not tell two pages apart: people write a path either way. */
    private function key(string $url): string
    {
        return rtrim($url, '/');
    }

    /**
     * The path the way the protocol wants it: an address typed in letters outside ASCII is
     * percent-encoded, one that is already encoded stays as it is. The host is left alone.
     */
    private function encode(string $url): string
    {
        if (preg_match('~^(https?://[^/?#]*)(.*)$~is', $url, $parts) !== 1) {
            return $url;
        }

        return $parts[1] . preg_replace_callback(
            '/[^\x21-\x7E]/',
            static fn (array $byte): string => rawurlencode($byte[0]),
            $parts[2]
        );
    }
}
