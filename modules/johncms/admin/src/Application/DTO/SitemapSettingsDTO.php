<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

final readonly class SitemapSettingsDTO
{
    /**
     * @param list<string> $excluded
     * @param list<string> $additional
     */
    public function __construct(
        public array $excluded,
        public array $additional,
    ) {
    }

    /** The lists as they are typed into the form, an address on a line. */
    public static function fromText(string $excluded, string $additional): self
    {
        return new self(self::lines($excluded), self::lines($additional));
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        $lines = array_map(trim(...), explode("\n", $text));

        return array_values(array_unique(array_filter($lines, static fn (string $line): bool => $line !== '')));
    }
}
