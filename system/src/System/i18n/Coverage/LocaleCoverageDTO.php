<?php

declare(strict_types=1);

namespace Johncms\System\i18n\Coverage;

/**
 * How much of the site is translated into one language, domain by domain.
 */
final readonly class LocaleCoverageDTO
{
    /**
     * @param list<DomainCoverageDTO> $domains The least translated first.
     */
    public function __construct(
        public string $locale,
        public array $domains,
    ) {
    }

    public function total(): int
    {
        return array_sum(array_map(static fn (DomainCoverageDTO $domain): int => $domain->total ?? 0, $this->domains));
    }

    public function translated(): int
    {
        return array_sum(array_map(static fn (DomainCoverageDTO $domain): int => $domain->translated, $this->domains));
    }

    public function missing(): int
    {
        return $this->total() - $this->translated();
    }

    public function percent(): int
    {
        return CoveragePercent::of($this->translated(), $this->total());
    }

    public function domain(string $name): ?DomainCoverageDTO
    {
        return array_find($this->domains, static fn (DomainCoverageDTO $domain): bool => $domain->domain === $name);
    }
}
