<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\Console;

use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'mail:import-legacy', description: 'Import legacy personal messages while the site is offline.')]
final class ImportLegacyMailCommand extends Command
{
    public function __construct(private readonly LegacyMailImportRepositoryInterface $import)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(name: 'offline', mode: InputOption::VALUE_NONE, description: 'Confirm that writes and reads on the legacy site have been stopped.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (! $input->getOption('offline')) {
            $io->error('Stop legacy mail traffic before running the import and pass --offline.');

            return self::INVALID;
        }

        $started = microtime(true);
        $report = $this->import->run();
        $io->table(['Category', 'Messages'], array_map(null, array_keys($report), array_values($report)));
        $io->note(sprintf('Elapsed time: %.2f seconds', microtime(true) - $started));

        return self::SUCCESS;
    }
}
