---
source: decc20f81a
---

# Task scheduler (schedule)

JohnCMS has a built-in scheduler for periodic tasks:

* `schedule:list` — list registered tasks
* `schedule:run` — run tasks due in the current minute

## Quick start

### List tasks

```bash
php system/bin/console schedule:list
```

### Run due tasks

```bash
php system/bin/console schedule:run --no-interaction
```

## Registering a task

Tasks are declared with the `AsScheduledTask` attribute on the console command class:

```php
#[AsCommand(name: 'sitemap:generate', description: 'Generate sitemap')]
#[AsScheduledTask(expression: '0 3 * * *', withoutOverlapping: true)]
final class SitemapGenerateCommand extends Command
{
    // ...
}
```

Supported parameters:

* `expression` — cron expression (required)
* `timezone` — timezone used to calculate the schedule
* `arguments` — arguments/options passed to the command when the scheduler runs it
* `withoutOverlapping` — prevents parallel runs of the same task
* `description` — task description shown by `schedule:list`

## withoutOverlapping

With `withoutOverlapping: true`, the scheduler uses a file lock. Lock files are created in:

```
data/cache/schedule
```

This prevents the same task from running again before its previous run has finished.

## Running from cron

The scheduler is designed to be run once a minute by an external cron mechanism (system cron, a hosting panel scheduler, a container scheduler, and so on).

Recommended command:

```
php /app/system/bin/console schedule:run --no-interaction
```

`/app/system/bin/console` is an example path for a Docker environment. In your cron configuration, use the correct absolute path to the project's `system/bin/console` file, taking the document root and working directory on the server into account.

## Is cron running?

The admin panel monitors the scheduler. Each `schedule:run` invocation writes its time to `data/schedule/last-run` before running tasks, so a stuck task does not look like a stopped cron job. The file is outside `data/cache`, so clearing the cache does not affect it.

The **System** block on the dashboard shows the scheduler status and the time of its last run. If it has not run for more than 10 minutes, the status is “Stopped”; if it has never run, it is “Not started.” In either case, a red row appears in the **Needs attention** block, and the **System** block shows a ready-to-use crontab entry with your site path. These blocks are visible to users who manage site settings.

If cron is configured but the panel says the scheduler has not run:

* Check that the task actually runs; for example, run the crontab command manually as the same user.
* Check that this user can write to `data/schedule/`. Without that, the run time is not saved even though tasks are running.

## Common cron expressions

* Every minute: `* * * * *`
* Every hour (at the start of the hour): `0 * * * *`
* Every day at 03:00: `0 3 * * *`

## Common problems

* Invalid cron expression — the task is skipped and the error is logged.
* Command not found — check `#[AsCommand(name: ...)]`.
* The task is continually skipped due to overlap — check whether an old process is still running.
* The panel says the scheduler is stopped — see “Is cron running?” above.

## See also

* [Console commands](commands.md)
* [Troubleshooting](../basics/troubleshooting.md)
