<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\Services;

use Closure;
use Gettext\TranslatorFunctions;
use Johncms\AdminTasks\AdminTaskRegistry;
use Johncms\AdminTasks\AdminTaskRunner;
use Johncms\AdminTasks\AdminTaskStatus;
use Johncms\AdminTasks\AsAdminTask;
use Johncms\AdminTasks\FileAdminTaskStorage;
use Johncms\Modules\Admin\Application\DTO\SystemUpdateDTO;
use Johncms\Modules\Admin\Application\Services\SystemUpdateSteps;
use Johncms\Modules\Admin\Application\UseCases\RunSystemUpdateStepUseCase;
use Johncms\Scheduler\ScheduleMutexInterface;
use Johncms\System\i18n\Translator;
use Johncms\Updates\SystemUpdateLock;
use Johncms\Updates\SystemUpdateStateInterface;
use Johncms\Updates\UpdateFollowUpInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The page that finishes an update shows one step at a time and can run it without cron: the
 * update of the system first, then what the modules leave for later.
 */
final class SystemUpdateStepsTest extends TestCase
{
    private string $directory;

    private FileAdminTaskStorage $storage;

    private bool $required = true;

    private bool $followUpNeeded = true;

    /** @var list<string> Keys of the locks somebody else holds. */
    private array $held = [];

    /** @var list<string> */
    private array $ran = [];

    private int $exitCode = Command::SUCCESS;

    protected function setUp(): void
    {
        TranslatorFunctions::register(new Translator());
        $this->directory = sys_get_temp_dir() . '/johncms-update-steps-' . uniqid();
        $this->storage = new FileAdminTaskStorage($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testTheStepsAreRunOneAfterAnother(): void
    {
        $overview = $this->steps()->overview();
        self::assertSame([SystemUpdateDTO::READY, 'system:update', false], [$overview->status, $overview->command, $overview->followUp]);
        self::assertStringEndsWith('system/bin/console system:update', $overview->consoleCommand);

        $this->press('system:update');
        $overview = $this->steps()->overview();
        self::assertSame([SystemUpdateDTO::READY, 'test:follow-up', true], [$overview->status, $overview->command, $overview->followUp]);

        $this->press('test:follow-up');
        self::assertSame(SystemUpdateDTO::DONE, $this->steps()->overview()->status);
        self::assertSame(['system:update', 'test:follow-up'], $this->ran);
    }

    /** The button pressed twice, or a page left open since the step before. */
    public function testOnlyTheStepShownOnThePageIsRun(): void
    {
        $this->press('test:follow-up');
        $this->press('cache:clear');
        self::assertSame([], $this->ran);

        $this->required = false;
        $this->press('system:update');
        self::assertSame([], $this->ran);
    }

    public function testAFailureIsShownWithItsReportAndCanBeRunAgain(): void
    {
        $this->exitCode = Command::FAILURE;
        $this->press('system:update');

        $overview = $this->steps()->overview();
        self::assertSame(SystemUpdateDTO::FAILED, $overview->status);
        self::assertStringContainsString('report of system:update', $overview->output);

        $this->exitCode = Command::SUCCESS;
        $this->press('system:update');
        self::assertSame(['system:update', 'system:update'], $this->ran);
        self::assertSame('test:follow-up', $this->steps()->overview()->command);
    }

    /** The hosting killed the process: the state says "running", and nobody holds the lock. */
    public function testARunThatWasCutOffIsNotTakenForOneThatGoesOn(): void
    {
        $this->storage->markRunning('system:update');

        self::assertFalse($this->steps()->isRunning());
        self::assertSame(SystemUpdateDTO::INTERRUPTED, $this->steps()->overview()->status);
    }

    public function testAnUpdateStartedElsewhereIsSeenAndNotJoined(): void
    {
        foreach (['johncms.system.update', 'admin-task|system:update', 'admin-task|test:follow-up'] as $lock) {
            $this->held = [$lock];

            self::assertSame(SystemUpdateDTO::RUNNING, $this->steps()->overview()->status, $lock);
            $this->press('system:update');
        }

        self::assertSame([], $this->ran);
        self::assertNotSame(AdminTaskStatus::Failed, $this->storage->getState('system:update')?->status);
    }

    private function press(string $command): void
    {
        $application = new Application();
        $application->addCommands($this->commands());

        (new RunSystemUpdateStepUseCase($this->steps(), $this->runner(), $application))->execute($command);
    }

    private function steps(): SystemUpdateSteps
    {
        $state = $this->createStub(SystemUpdateStateInterface::class);
        $state->method('isRequired')->willReturnCallback(fn (): bool => $this->required);

        $followUp = $this->createStub(UpdateFollowUpInterface::class);
        $followUp->method('commandName')->willReturn('test:follow-up');
        $followUp->method('isNeeded')->willReturnCallback(fn (): bool => $this->followUpNeeded);

        return new SystemUpdateSteps(
            $state,
            new SystemUpdateLock($this->mutex()),
            new AdminTaskRegistry($this->commands()),
            $this->runner(),
            $this->storage,
            [$followUp],
        );
    }

    private function runner(): AdminTaskRunner
    {
        return new AdminTaskRunner($this->storage, $this->mutex(), new NullLogger());
    }

    private function mutex(): ScheduleMutexInterface
    {
        $mutex = $this->createStub(ScheduleMutexInterface::class);
        $mutex->method('acquire')->willReturnCallback(fn (string $key): ?string => in_array($key, $this->held, true) ? null : $key);

        return $mutex;
    }

    /** @return list<Command> */
    private function commands(): array
    {
        $execute = function (string $name): int {
            $this->ran[] = $name;
            if ($this->exitCode === Command::SUCCESS) {
                $name === 'system:update' ? $this->required = false : $this->followUpNeeded = false;
            }

            return $this->exitCode;
        };

        return [
            new #[AsAdminTask(title: 'Update', background: true, listed: false)] class ('system:update', $execute) extends Command {
                public function __construct(string $name, private readonly Closure $run)
                {
                    parent::__construct($name);
                }

                protected function execute(InputInterface $input, OutputInterface $output): int
                {
                    $output->writeln('report of ' . $this->getName());

                    return ($this->run)((string) $this->getName());
                }
            },
            new #[AsAdminTask(title: 'Move the files', background: true)] class ('test:follow-up', $execute) extends Command {
                public function __construct(string $name, private readonly Closure $run)
                {
                    parent::__construct($name);
                }

                protected function execute(InputInterface $input, OutputInterface $output): int
                {
                    return ($this->run)((string) $this->getName());
                }
            },
        ];
    }
}
