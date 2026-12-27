<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Services;

use Gettext\TranslatorFunctions;
use Johncms\AdminTasks\AdminTaskDefinition;
use Johncms\AdminTasks\AdminTaskRegistry;
use Johncms\AdminTasks\AdminTaskRunner;
use Johncms\AdminTasks\AdminTaskStatus;
use Johncms\AdminTasks\FileAdminTaskStorage;
use Johncms\Modules\Admin\Application\DTO\SystemUpdateDTO;
use Johncms\Updates\SystemUpdateLock;
use Johncms\Updates\SystemUpdateStateInterface;
use Johncms\Updates\UpdateFollowUpInterface;

/**
 * What is left of the update of the site, one step at a time: system:update itself, then the work
 * the modules leave for later.
 */
final readonly class SystemUpdateSteps
{
    private const string UPDATE_COMMAND = 'system:update';

    /**
     * @param iterable<UpdateFollowUpInterface> $followUps
     */
    public function __construct(
        private SystemUpdateStateInterface $state,
        private SystemUpdateLock $lock,
        private AdminTaskRegistry $registry,
        private AdminTaskRunner $runner,
        private FileAdminTaskStorage $storage,
        private iterable $followUps,
    ) {
    }

    public function overview(): SystemUpdateDTO
    {
        if ($this->isRunning()) {
            return new SystemUpdateDTO(SystemUpdateDTO::RUNNING);
        }

        $step = $this->current();
        if ($step === null) {
            return new SystemUpdateDTO(
                status: SystemUpdateDTO::DONE,
                output: $this->storage->getState(self::UPDATE_COMMAND)->output ?? '',
            );
        }

        $last = $this->storage->getState($step->commandName);
        $translator = TranslatorFunctions::getTranslator();

        return new SystemUpdateDTO(
            status: match ($last?->status) {
                AdminTaskStatus::Failed  => SystemUpdateDTO::FAILED,
                AdminTaskStatus::Running => SystemUpdateDTO::INTERRUPTED,
                default                  => SystemUpdateDTO::READY,
            },
            command: $step->commandName,
            followUp: $step->commandName !== self::UPDATE_COMMAND,
            title: $translator->dgettext($step->domain, $step->title),
            description: $step->description === null ? '' : $translator->dgettext($step->domain, $step->description),
            consoleCommand: 'php ' . ROOT_PATH . 'system/bin/console ' . $step->commandName,
            output: $last?->status === AdminTaskStatus::Failed ? $last->output : '',
        );
    }

    /** Wherever it was started: the panel, the scheduler or the console. */
    public function isRunning(): bool
    {
        if ($this->lock->isHeld()) {
            return true;
        }

        $commands = [self::UPDATE_COMMAND];
        foreach ($this->followUps as $followUp) {
            $commands[] = $followUp->commandName();
        }

        foreach ($commands as $command) {
            $task = $this->registry->find($command);
            if ($task !== null && $this->runner->isRunning($task)) {
                return true;
            }
        }

        return false;
    }

    /** The step to run now; null when the site is up to date. */
    public function current(): ?AdminTaskDefinition
    {
        if ($this->state->isRequired()) {
            return $this->registry->find(self::UPDATE_COMMAND);
        }

        foreach ($this->followUps as $followUp) {
            if ($followUp->isNeeded()) {
                return $this->registry->find($followUp->commandName());
            }
        }

        return null;
    }
}
