<?php

declare(strict_types=1);

namespace Johncms\System\i18n\Coverage;

/**
 * How much of one translation domain is translated into one language.
 */
final readonly class DomainCoverageDTO
{
    public function __construct(
        public string $domain,
        /** The name of the module, or null for the domains of the core. */
        public ?string $moduleName,
        /** The strings of the template, or null when the domain has none: there is nothing to compare with. */
        public ?int $total,
        public int $translated,
        /** Whether the domain has a .po of the language at all. */
        public bool $hasFile,
    ) {
    }

    public function missing(): int
    {
        return ($this->total ?? 0) - $this->translated;
    }

    /** Null when the domain has no template. */
    public function percent(): ?int
    {
        return $this->total === null ? null : CoveragePercent::of($this->translated, $this->total);
    }
}
