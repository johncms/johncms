---
source: 317ca8cded
---

# Database migrations

The JohnCMS database schema is described by migrations: files that each make one change to the database. A fresh installation and an update to an existing site follow the same path and apply the same migrations. The system has no second description of its tables.

The system keeps track of which migrations the database has run. Applied migrations are recorded in the `migrations` table. This makes rerunning safe and means a restored database dump has the state it was created with.

## Commands

```bash
php system/bin/console migrate            # apply all pending migrations
php system/bin/console migrate --dry-run  # show what would be applied without changing anything
php system/bin/console migrate:status     # show what was applied and what is pending
```

It is safe to run `migrate` more than once: already-applied migrations are skipped.

### Updating without the console

If you do not have console access, open the **System update** page (`/admin/update`) in the admin panel and click “Update the system”. It applies the migrations and does everything else that is needed after the files have been replaced. It does not need the scheduler: the update starts right away.

::: warning Large database
A hosting may limit how long a page can work, and a long update will be cut off halfway. For a large database the console is safer, because it has no such limit:

```bash
php /path/to/site/system/bin/console system:update
```

If there is no console, create a cron job with this command in the control panel of the hosting, let it run once and delete it. An interrupted update can be run again: what has already been done is skipped.
:::

Until the update is complete, the admin panel displays a notice on every page and offers a button.

### Rollback

```bash
php system/bin/console migrate:rollback
```

Rollback is a development tool, not an operations tool: it reverses a step that data may already depend on, and anything that step added is lost. Most migrations refuse to roll back. On a site with debug mode disabled, the command requires an explicit `--force`.

## If a migration fails

The run stops at the failed migration, which is **not** recorded in the log; the next run starts from it. MySQL does not roll back table structure changes, so the migration may have completed part of its work. The error message explains this.

Read the message, fix the cause (usually missing database user permissions or an existing table), then run `migrate` again.

**Back up the database before updating the site.** This is the only way to restore it if something goes wrong.

## For module developers

Module migrations are in `modules/<vendor>/<module>/migrations/`; core migrations are in `system/migrations/`. A migration source is named by the module alias (`forum`), not its key (`johncms/forum`). Create migrations with:

```bash
php system/bin/console make:migration forum add_slug_to_sections --table=forum_sections
php system/bin/console make:migration forum create_widgets_table --table=widgets --create
```

The file returns an anonymous class:

```php
<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->create('forum_sections', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->integer('parent')->unsigned()->default(0)->index();
            $table->string('slug')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $this->schema->dropIfExists('forum_sections');
    }
};
```

Migrations have access to only two things: `$this->schema` for changing the structure and `$this->db` for queries.

### Rules

* **No models, repositories, services, or configuration.** A migration is a historical record: one written today must run unchanged years from now on someone else's site, where the surrounding code may have changed. Move data with queries through `$this->db`.
* **Do not edit a released migration.** Fix an error with a new migration. `migrate:status` warns if a file changed after it was applied.
* **A migration must not change another module's tables.**
* **Use only what `TableDefinition` provides.** Database-specific features will not survive a change in the database layer.

`down()` is optional. Leaving it out means the migration refuses to roll back; it does not mean data loss.

### File name

`2026_09_01_120000_add_slug_to_sections.php` contains a timestamp and description. The migration log identifies a migration by its **source and version**, not the file name: two modules can have migrations in the same minute, and an author can change the description. The source name is the module directory name; do not rename it after its migrations have been applied anywhere.
