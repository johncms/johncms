---
source: cdcf3af325
---

# Console commands

JohnCMS has a single console entry point:

```bash
php system/bin/console
```

The command prints a list of all available CLI commands and their descriptions.

The console creates only the command being run. Therefore, commands that do not need the database — `list`, `cache:clear`, `twig:lint`, and others — also work when the database is unavailable.

## Basic commands

### List commands

```bash
php system/bin/console list
```

### Show command help

```bash
php system/bin/console help schedule:run
```

## Current project commands

Commands available in the current version:

* `migrate` — apply database migrations (see [Database migrations](../database/migrations.md))
* `migrate:status` — show what has been applied and what is pending
* `migrate:rollback` — roll back the last migration run (for development)
* `make:migration` — create a migration
* `i18n:scan` — scan source files and generate POT files
* `i18n:translate` — generate `*.lng.php` from `*.po`
* `i18n:status` — how many strings of the interface are translated into each language; `--module` and `--locale` narrow the report, `--missing` lists the strings without a translation, `--strict` makes the command fail when a translation is incomplete (for CI)
* `mail:send-pending` — send the pending mail queue
* `mail:cleanup` — delete old delivered messages from the queue
* `module:list` — list all modules known to the site and their status (see [Installing and removing modules](../modules/installation.md))
* `module:install`, `module:update`, `module:enable`, `module:disable`, `module:uninstall` — install, update, enable, disable, and remove a module
* `module:sync` — write shipped modules to the site state file and remove modules that are no longer present
* `module:publish-assets` — copy assets from installed modules to `public/modules`
* `system:update` — run migrations, synchronize declarations and permissions, run module update hooks, and check and clear the cache (see [Permissions](../modules/permissions.md))
* `auth:cleanup` — remove invalid sessions, expired password recovery links, and old login audit records (see [Login audit](../users/login-audit.md))
* `auth:migrate-legacy-access`, `auth:drop-legacy-columns` — repeat the migration of 9.9 access rights by hand (`system:update` does it the first time) and remove the old columns (see [Upgrade from version 9.9](../getting-started/upgrade-from-9-9.md))
* `forum:cleanup-orphan-files` — clean up orphaned forum files
* `forum:convert-profile-links` — rewrite old links to profiles in the forum posts (see [Upgrade from version 9.9](../getting-started/upgrade-from-9-9.md))
* `sitemap:generate` — generate a sitemap
* `schedule:list` — list scheduled tasks
* `schedule:run` — run tasks due in the current minute
* `router:list` — list registered routes
* `twig:lint` — check the syntax of all Twig templates
* `twig:compile` — compile the active theme's templates into the cache
* `twig:ide-config` — generate `ide-twig.json`, which IDEs use to find templates such as `@namespace/...`
* `cache:clear` — clear all of `data/cache`: application cache, compiled container, routes, and templates
* `cache:pool:clear` — clear the application cache; with tags, clear only matching entries (see [Caching](../basics/caching.md))
* `cache:pool:prune` — free space used by expired and invalidated cache entries
* `admin-tasks:run-queued` — run maintenance tasks queued from the admin panel (see [Maintenance tasks in the admin panel](maintenance-tasks.md))

### List all router routes

```bash
php system/bin/console router:list
```

### Show route details

```bash
php system/bin/console router:list --details
```

### Clear the application cache

Clear everything, including the compiled container and templates. Use this after a CMS update:

```bash
php system/bin/console cache:clear
```

Clear only data cached by modules, leaving the container and templates untouched:

```bash
php system/bin/console cache:pool:clear
```

Clear only entries with specific tags:

```bash
php system/bin/console cache:pool:clear news counters
```

## Running in Docker

If the project runs through Docker Compose, commands are usually run inside the `php-fpm` container:

```bash
docker exec -it $(docker ps -q -f name=${COMPOSE_PROJECT_NAME}.php-fpm) php system/bin/console list
```

## Adding a command

1. Create a class that extends `Symfony\Component\Console\Command\Command`.
2. Add the `#[AsCommand(...)]` attribute with the command name and description.
3. Use `SymfonyStyle` for output.

```php
<?php

declare(strict_types=1);

namespace Mysite\MyModule\Application\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'my-module:cleanup', description: 'Delete drafts nobody has touched for a year')]
final class CleanupDraftsCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        // ...
        $io->success('Done.');

        return self::SUCCESS;
    }
}
```

A command that works with module data must be in that module; otherwise, disabling the module breaks container compilation.

### Registration

You do not need to register a command separately. The system adds Symfony's standard `console.command` tag because the class extends `Command`. The class only needs to be declared with `autoconfigure()`. The `load()` block in the module's `config/services.php` does this:

```php
$services->load(
    'Mysite\\MyModule\\Application\\',
    dirname(__DIR__) . '/src/Application'
)
    ->autowire()
    ->autoconfigure()
    ->public();
```

If the class is declared with a separate `set()` call without `autoconfigure()`, add the tag explicitly:

```php
$services->set(CleanupDraftsCommand::class)->autowire()->tag('console.command');
```

The command then appears in `system/bin/console list`.

### Commands are created only when run

The console builds its command list from the `#[AsCommand]` attribute without creating the command objects. A command and all its constructor dependencies are built only when it runs. This has three consequences:

* A command's dependencies do not affect other commands. If it needs a database, only that command fails when the database is unavailable.
* The description must also be in the attribute. The console has to create a command without a description to show it in `list`.
* A command that sets its name through `setName()` in `configure()` works, but is created every time the console runs, along with all its dependencies. If it needs a database, no command can run without the database.

### Examples in the code

For working implementations, see:

* `system/src/Console/Commands/I18nScanCommand.php`
* `system/src/Console/Commands/I18nTranslateCommand.php`
* `system/src/Console/Commands/ScheduleListCommand.php`
* `system/src/Console/Commands/ScheduleRunCommand.php`
* `system/src/Console/Commands/CronSendEmailCommand.php`
* `modules/johncms/forum/src/Application/Console/CleanupOrphanFilesCommand.php` — module command

For scheduler examples (using the scheduling attribute), see:

* `system/src/Scheduler/AsScheduledTask.php`
* `system/src/Scheduler/ScheduleRunner.php`
* `system/src/Scheduler/ScheduledTaskRegistry.php`

## See also

* [Task scheduler (schedule)](scheduler.md)
* [Maintenance tasks in the admin panel](maintenance-tasks.md)
* [Configuration files (configs)](../basics/configuration.md)
