<?php

declare(strict_types=1);

namespace Johncms\View\Twig\Runtime;

use Carbon\Carbon;
use Johncms\System\i18n\Translator;
use Johncms\Utils\DateFormatterInterface;
use Johncms\Utils\ShortNumberFormatter;
use Twig\Extension\RuntimeExtensionInterface;

final readonly class FormatRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private DateFormatterInterface $dateFormatter,
        private Translator $translator,
    ) {
    }

    public function formatNumber(int|float $number): string
    {
        return ShortNumberFormatter::format($number);
    }

    public function displayDate(int $timestamp): string
    {
        return $this->dateFormatter->format($timestamp);
    }

    public function formatSize(int $bytes): string
    {
        return format_size($bytes);
    }

    /**
     * The months by name, in the language of the page, for a list to choose from.
     *
     * @return array<int, string> Keyed by the number of the month.
     */
    public function monthNames(): array
    {
        $names = [];
        for ($month = 1; $month <= 12; $month++) {
            $names[$month] = mb_ucfirst(Carbon::createFromDate(2000, $month, 1)->locale($this->translator->getLocale())->isoFormat('MMMM'));
        }

        return $names;
    }
}
