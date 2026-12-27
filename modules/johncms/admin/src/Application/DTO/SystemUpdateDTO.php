<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\DTO;

final readonly class SystemUpdateDTO
{
    public const string RUNNING = 'running';
    public const string READY = 'ready';
    public const string FAILED = 'failed';
    /** Started and never finished: the hosting stopped the process. */
    public const string INTERRUPTED = 'interrupted';
    public const string DONE = 'done';

    /**
     * @param string $command        The step to run, empty when nothing is left.
     * @param bool   $followUp       The system itself is up to date, the step is the work of a module.
     * @param string $consoleCommand The same step for the console of the server.
     * @param string $output         The report of the last run of the step.
     */
    public function __construct(
        public string $status,
        public string $command = '',
        public bool $followUp = false,
        public string $title = '',
        public string $description = '',
        public string $consoleCommand = '',
        public string $output = '',
    ) {
    }
}
