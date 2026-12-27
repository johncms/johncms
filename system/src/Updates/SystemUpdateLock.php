<?php

declare(strict_types=1);

namespace Johncms\Updates;

use Johncms\Scheduler\ScheduleMutexInterface;
use RuntimeException;

final readonly class SystemUpdateLock
{
    private const string KEY = 'johncms.system.update';

    public function __construct(private ScheduleMutexInterface $mutex)
    {
    }

    /** Whether an update is running now, wherever it was started. */
    public function isHeld(): bool
    {
        $lock = $this->mutex->acquire(self::KEY);
        if ($lock === null) {
            return true;
        }
        $this->mutex->release($lock);

        return false;
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function run(callable $operation): mixed
    {
        $lock = $this->mutex->acquire(self::KEY);
        if ($lock === null) {
            throw new RuntimeException('Cannot acquire the system update lock. Another update may be running.');
        }
        try {
            return $operation();
        } finally {
            $this->mutex->release($lock);
        }
    }
}
