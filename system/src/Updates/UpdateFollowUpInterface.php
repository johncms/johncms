<?php

declare(strict_types=1);

namespace Johncms\Updates;

/**
 * Work of a module left after system:update, too long or too optional to be a part of it. The
 * update page of the panel offers it once the system itself is up to date. A module implements
 * the interface and is found by it, like the other extension points.
 */
interface UpdateFollowUpInterface
{
    /** The console command that does the work; it carries #[AsAdminTask] with a title. */
    public function commandName(): string;

    public function isNeeded(): bool;
}
