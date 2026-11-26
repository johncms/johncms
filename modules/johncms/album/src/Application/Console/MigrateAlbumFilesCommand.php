<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Console;

use Johncms\AdminTasks\AdminTaskGroup;
use Johncms\AdminTasks\AsAdminTask;
use Johncms\Modules\Album\Application\Services\AlbumFileMigration;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'album:migrate-files', description: 'Move album photos off the public disk.')]
#[AsAdminTask(
    title: 'Move album photos to private storage',
    description: 'Moves the photos and removes old public copies that are no longer referenced.',
    background: true,
    domain: 'album',
    group: AdminTaskGroup::Update
)]
final class MigrateAlbumFilesCommand extends Command
{
    public function __construct(private readonly AlbumFileMigration $migration)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(name: 'delete-orphans', mode: InputOption::VALUE_NONE, description: 'Delete unreferenced files from the old album directory.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $deleteOrphans = (bool) $input->getOption('delete-orphans');
        $report = $this->migration->run($deleteOrphans);
        $io->table([], [
            [d__('album', 'Photos moved'), $report['moved']],
            [d__('album', 'Previews used in place of originals'), $report['previews']],
            [d__('album', 'Photos without files'), $report['missing']],
            [d__('album', 'File operations failed'), $report['errors']],
            [d__('album', 'Old copies removed'), $report['removed']],
        ]);
        if ($report['orphans'] !== []) {
            $io->section($deleteOrphans ? d__('album', 'Unreferenced files deleted') : d__('album', 'Unreferenced files found'));
            $io->listing($report['orphans']);
        }

        return $report['errors'] === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
