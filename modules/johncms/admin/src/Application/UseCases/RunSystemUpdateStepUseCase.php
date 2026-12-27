<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\AdminTasks\AdminTaskBusyException;
use Johncms\AdminTasks\AdminTaskRunner;
use Johncms\Modules\Admin\Application\Services\SystemUpdateSteps;
use Symfony\Component\Console\Application;

/** Runs the step of the update here and now, so that a site without cron can finish it too. */
final readonly class RunSystemUpdateStepUseCase
{
    public function __construct(
        private SystemUpdateSteps $steps,
        private AdminTaskRunner $runner,
        private Application $application,
    ) {
    }

    /**
     * @param string $command The step the visitor has seen on the page: a second press of the
     *                        button must not start the one after it.
     */
    public function execute(string $command): void
    {
        $step = $this->steps->isRunning() ? null : $this->steps->current();
        if ($step === null || $step->commandName !== $command) {
            return;
        }

        try {
            $this->runner->run($step, $this->application);
        } catch (AdminTaskBusyException) {
            // Started somewhere else a moment ago: the page shows that it is running.
        }
    }
}
