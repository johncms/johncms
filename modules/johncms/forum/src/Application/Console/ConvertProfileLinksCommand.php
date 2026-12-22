<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Console;

use Johncms\Http\SiteBaseUrl;
use Johncms\Modules\Forum\Application\UseCases\ConvertProfileLinksUseCase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * A command rather than a migration: which links are the site's own is told by its settings.
 */
#[AsCommand(name: 'forum:convert-profile-links', description: 'Rewrite the old links to profiles in the posts with the current addresses')]
final class ConvertProfileLinksCommand extends Command
{
    public function __construct(
        private readonly ConvertProfileLinksUseCase $convert,
        private readonly SiteBaseUrl $siteBaseUrl,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('host', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Another name the site had, besides the one in its settings');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Count the links without changing the posts');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        /** @var list<string> $hosts */
        $hosts = $input->getOption('host');
        $hosts = array_values(array_filter([$this->siteBaseUrl->resolve(), ...$hosts]));
        $dryRun = (bool) $input->getOption('dry-run');

        $io->writeln('Links of this site: ' . ($hosts === [] ? 'without a host only' : implode(', ', $hosts)));
        $result = $this->convert->execute($hosts, $dryRun);
        $io->success(sprintf($dryRun ? 'Links to rewrite: %d, in %d post(s).' : 'Rewritten links: %d, in %d post(s).', $result['links'], $result['posts']));

        return self::SUCCESS;
    }
}
