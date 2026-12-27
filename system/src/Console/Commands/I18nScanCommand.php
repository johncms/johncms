<?php

declare(strict_types=1);

namespace Johncms\Console\Commands;

use Gettext\Generator\PoGenerator;
use Gettext\Scanner\PhpScanner;
use Gettext\Translations;
use Johncms\System\i18n\AdminTaskScanner;
use Johncms\System\i18n\ScanDomain;
use Johncms\System\i18n\ScanDomainResolver;
use Johncms\System\i18n\TwigScanner;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Twig\Environment;

#[AsCommand(
    name: 'i18n:scan',
    description: 'Scan source files and generate POT templates',
    aliases: ['scan'],
)]
final class I18nScanCommand extends Command
{
    public function __construct(
        private readonly Environment $twig,
        private readonly Environment $mailTwig,
        private readonly ScanDomainResolver $domains,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'module',
            null,
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Write the template of this module only: its alias or key. A module installed through Composer is scanned only when named here.'
        );
        $this->addOption(
            'domain',
            null,
            InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
            'Write the template of this domain only, such as system.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<string> $modules */
        $modules = $input->getOption('module');
        /** @var list<string> $requestedDomains */
        $requestedDomains = $input->getOption('domain');
        $domains = $this->domains->resolve($modules);

        $written = $this->written($domains, $modules, $requestedDomains);

        if ($written === []) {
            $io->error('No such domain or module with a locale directory: ' . implode(', ', [...$modules, ...$requestedDomains]) . '.');
            return self::FAILURE;
        }

        // Every domain is scanned even when one template is asked for: a module writes into
        // other domains as well (d__('system', …)), and a template written from part of the
        // sources would lose those strings.
        $translationsByDomain = [];
        foreach ($domains as $domain) {
            $translationsByDomain[$domain->name] = Translations::create($domain->name);
        }

        $twigScanner = new TwigScanner($this->twig, $translationsByDomain, $this->mailTwig);
        $adminTaskScanner = new AdminTaskScanner($translationsByDomain);
        $scanner = new PhpScanner(...array_values($translationsByDomain));
        $scanner->setFunctions(
            [
                '__'  => 'gettext',
                'd__' => 'dgettext',
                'translatableLabel' => 'dgettext',
                'translatable' => 'gettext',
                'n__' => 'ngettext',
                'dn__' => 'dngettext',
                'p__' => 'pgettext',
                'dp__' => 'dpgettext',
                'np__' => 'npgettext',
                'dnp__' => 'dnpgettext',
            ]
        );

        foreach ($domains as $domain) {
            $files = [];

            foreach ($domain->directories as $directory) {
                $files = [...$files, ...$this->recursiveScan($directory)];
            }

            foreach ($domain->files as $fileToScan) {
                $files[] = str_replace('\\', '/', $fileToScan);
            }

            sort($files, SORT_STRING);
            $scanner->setDefaultDomain($domain->name);
            $twigScanner->setDefaultDomain($domain->name);

            foreach ($files as $file) {
                if (str_ends_with($file, '.twig')) {
                    $twigScanner->scanFile($file);
                    continue;
                }

                $scanner->scanFile($file);
                $adminTaskScanner->scanFile($file);
            }
        }

        $generator = new PoGenerator();
        // The Twig scanner writes into the very objects the PHP scanner was built with, so both
        // passes end up in one .pot per domain.
        $scannedTranslations = $scanner->getTranslations();

        foreach ($written as $domain) {
            $domainTranslations = $scannedTranslations[$domain->name] ?? Translations::create($domain->name);
            $generator->generateFile($domainTranslations, $domain->target . '/' . $domain->name . '.pot');
            $io->text(sprintf('%s → %s/%s.pot', $domain->name, $domain->target, $domain->name));
        }

        $io->success('Language templates have been created successfully.');
        return self::SUCCESS;
    }

    /**
     * The domains whose templates are written: every one, or those asked for by name.
     *
     * @param list<ScanDomain> $domains
     * @param list<string>     $modules Keys or aliases.
     * @param list<string>     $names
     *
     * @return list<ScanDomain>
     */
    private function written(array $domains, array $modules, array $names): array
    {
        if ($modules === [] && $names === []) {
            return $domains;
        }

        // A key names the module by its directory, and the domain is the alias: vendor/name is
        // matched against the end of the path of its locale directory.
        return array_values(
            array_filter(
                $domains,
                static function (ScanDomain $domain) use ($modules, $names): bool {
                    if (in_array($domain->name, $names, true) || in_array($domain->name, $modules, true)) {
                        return true;
                    }

                    foreach ($modules as $module) {
                        if (str_contains($module, '/') && str_ends_with($domain->target, '/' . $module . '/locale')) {
                            return true;
                        }
                    }

                    return false;
                }
            )
        );
    }

    /**
     * @return list<string>
     */
    private function recursiveScan(string $folder): array
    {
        if (! is_dir($folder)) {
            return [];
        }

        $directory = new RecursiveDirectoryIterator($folder);
        $iterator = new RecursiveIteratorIterator($directory);
        $fileList = [];

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = str_replace('\\', '/', $file->getPathname());
            if (preg_match('/^.+\.(?:twig|php)$/i', $path) === 1) {
                $fileList[] = $path;
            }
        }

        return $fileList;
    }
}
