<?php

declare(strict_types=1);

namespace Johncms\Console\Commands;

use Johncms\System\i18n\Coverage\DomainCoverageDTO;
use Johncms\System\i18n\Coverage\TranslationCoverage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'i18n:status',
    description: 'Show how much of the interface is translated',
)]
final class I18nStatusCommand extends Command
{
    public function __construct(
        private readonly TranslationCoverage $coverage,
        private readonly string $rootPath = ROOT_PATH,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'module',
            null,
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Only this domain: the alias of a module, or system.'
        );
        $this->addOption('locale', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only this language, such as de.');
        $this->addOption('missing', null, InputOption::VALUE_NONE, 'List the strings without a translation.');
        $this->addOption('strict', null, InputOption::VALUE_NONE, 'Fail when a string has no translation or a module has no template, for CI.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<string> $modules */
        $modules = $input->getOption('module');
        /** @var list<string> $requested */
        $requested = $input->getOption('locale');
        $installed = $this->locales();
        $unknown = array_diff($requested, $installed);

        if ($unknown !== []) {
            $io->error('No such language to translate into: ' . implode(', ', $unknown) . '.');
            return self::INVALID;
        }

        $rows = [];
        $missing = [];
        $found = [];
        $complete = true;

        foreach ($this->coverage->forLocales($requested === [] ? $installed : $requested) as $locale => $coverage) {
            foreach ($coverage->domains as $domain) {
                if ($modules !== [] && ! in_array($domain->domain, $modules, true)) {
                    continue;
                }

                $found[$domain->domain] = true;
                $complete = $complete && $domain->percent() === 100;
                $rows[] = [$locale, $domain->domain, $domain->translated, $domain->total ?? '-', $this->state($domain)];

                if ($domain->missing() > 0) {
                    $missing[] = [$locale, $domain->domain];
                }
            }
        }

        $unknownModules = array_diff($modules, array_keys($found));
        if ($unknownModules !== []) {
            $io->error('No such module with a locale directory: ' . implode(', ', $unknownModules) . '.');
            return self::INVALID;
        }

        $io->table(['Language', 'Domain', 'Translated', 'Strings', 'State'], $rows);

        if ($input->getOption('missing')) {
            foreach ($missing as [$locale, $domain]) {
                $io->section($locale . ': ' . $domain);
                foreach ($this->coverage->missing($locale, $domain) as $string) {
                    $context = $string->context === null ? '' : ' [' . $string->context . ']';
                    // Written raw: a string of the interface may carry tags the console would take for its own.
                    $output->writeln($string->original . $context . '  ' . ($string->references[0] ?? ''), OutputInterface::OUTPUT_RAW);
                }
            }
        }

        return $input->getOption('strict') && ! $complete ? self::FAILURE : self::SUCCESS;
    }

    private function state(DomainCoverageDTO $domain): string
    {
        return match (true) {
            $domain->total === null => 'no template, run i18n:scan',
            ! $domain->hasFile => 'no file',
            default => $domain->percent() . '%',
        };
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        $codes = array_map(
            static fn (string $path): string => pathinfo($path, PATHINFO_FILENAME),
            glob($this->rootPath . 'system/locale/*.ini') ?: []
        );

        return array_values(array_diff($codes, [TranslationCoverage::SOURCE_LOCALE]));
    }
}
