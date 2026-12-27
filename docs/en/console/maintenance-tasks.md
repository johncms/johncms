---
source: b9d8d9074c
---

# Maintenance tasks in the admin panel

Some console commands can be run from the admin panel on the **Maintenance** page (`/admin/maintenance`, available to users with permissions ≥ 9). This is useful for routine operations such as clearing the cache or generating a sitemap when you do not have console access.

## How it works

A command appears on the maintenance page if its class has the `#[AsAdminTask]` attribute. The page shows a list of these commands, their status, their last output, and a button to run them.

There are two execution modes:

* **Synchronous (foreground)** — the command runs in the current request, and its output appears on the page when it finishes. Suitable for quick operations.
* **Background** — clicking the button only queues the task. The scheduler runs it separately. This avoids web server timeouts and prevents it from running again when the page is refreshed. Suitable for long operations.

## Marking a command

Add the `#[AsAdminTask]` attribute to the console command class:

```php
use Johncms\AdminTasks\AsAdminTask;
use Johncms\Scheduler\AsScheduledTask;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

#[AsCommand(name: 'cache:clear', description: 'Clear application cache files')]
#[AsAdminTask(title: 'Clear cache', description: 'Remove all application cache files')]
final class CacheClearCommand extends Command
{
    // ...
}
```

Attribute parameters:

* `title` — task title on the page (defaults to the command name).
* `description` — task description (defaults to the description from `#[AsCommand]`).
* `background` — if `true`, run the task in the background through the scheduler; defaults to `false` (synchronous).

Example of a background task:

```php
#[AsCommand(name: 'sitemap:generate', description: 'Generate sitemap and update robots.txt')]
#[AsScheduledTask(expression: '0 3 * * *', withoutOverlapping: true)]
#[AsAdminTask(title: 'Generate sitemap', description: 'Generate sitemap and update robots.txt', background: true)]
final class CronGenerateSitemapCommand extends Command
{
    // ...
}
```

The attributes are independent: `#[AsScheduledTask]` schedules execution, while `#[AsAdminTask]` makes the command appear on the maintenance page. You can use them together or separately.

## Processing the background queue

The `admin-tasks:run-queued` command runs background tasks. It has `#[AsScheduledTask(expression: '* * * * *')]`, so it runs automatically whenever the scheduler is called. **No separate cron configuration is required**; the existing `schedule:run` setup is enough (see [Task scheduler](scheduler.md)).

The command takes tasks from the queue, marks “stuck” tasks (for example, after a fatal process error) as failed, and runs each task with protection against parallel execution.

You can also process the queue manually:

```bash
php system/bin/console admin-tasks:run-queued
```

If the scheduler has not run for more than ten minutes, the page warns about it: without the scheduler, background tasks stay in the queue.

## A step after the system update

The **System update** page (`/admin/update`) runs `system:update` right away, without the queue and cron. If your module has something long to do after that, such as moving files, implement `Johncms\Updates\UpdateFollowUpInterface`. The page offers this work once the system itself is up to date:

```php
use Johncms\Updates\UpdateFollowUpInterface;

final readonly class MoveFilesFollowUp implements UpdateFollowUpInterface
{
    public function __construct(private FileMigration $migration)
    {
    }

    public function commandName(): string
    {
        return 'my-module:move-files';
    }

    public function isNeeded(): bool
    {
        return $this->migration->hasFilesToMove();
    }
}
```

* The command must have the `#[AsAdminTask]` attribute: the page shows its title and description.
* `isNeeded()` must return `false` once the work is done; otherwise, the page keeps offering it.
* The command must be safe to run again: a hosting may cut it off halfway.
* You do not need to register the class: it is found by its interface if it is declared with `autoconfigure()`.

## Data storage

Task state (status, exit code, output, timestamps) and lock files are stored in:

```
data/admin_tasks
```

The directory is intentionally outside `data/cache`, so `cache:clear` does not delete the queue and results while a task is running. It is created automatically on first use and needs no manual preparation.

## See also

* [Console commands](commands.md)
* [Task scheduler (schedule)](scheduler.md)
