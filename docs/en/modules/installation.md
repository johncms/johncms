---
source: 1e7e3d0fbb
---

# Installing and removing modules

A module is code that runs on the site with the site's privileges. Install only modules you trust.

## Where modules come from

Module files reach the site in one of three ways. The system does not care which:

* **composer** — `composer require vendor/module`. A package of type `johncms-module` stays in `vendor/`; the system finds it there;
* **zip archive** — through the admin panel or a command; the archive is unpacked into `modules/<vendor>/<module>/`;
* **manually** — the module folder is placed in `modules/<vendor>/<module>/` over FTP.

Having the files does not mean the module is running: its migrations have not run, and it is listed as discovered until installed. Installation is a separate step.

## In the admin panel

The **Modules** section (`/admin/modules`) shows three groups:

* **installed** — modules that are running (or disabled);
* **discovered** — files on disk that have not been installed;
* **requiring attention** — broken or incompatible modules, and modules whose installation did not finish, with an explanation.

Each action has a confirmation screen that explains what will happen. Installation, updates and removal also have a **run in background** checkbox. The task is sent to the scheduler and starts within a minute. This is for modules with long migrations: a web request has a time limit, but a background task does not. Enabling and disabling happen immediately: they only change a line in a file.

You need the **`system.modules.manage`** permission to open this section. No built-in role has it: installing a module executes third-party code, so this permission is granted deliberately. A super administrator can do everything without it.

### Installing from a file

The **Install module from file** button accepts a zip archive containing one folder with a `module.php` file. The archive is checked before it is unpacked: paths outside the module, symbolic links, excessive size and a missing manifest are rejected with an explanation, and nothing is written to disk.

If a module with the same key is already installed, the archive is treated as an update: the previous version is copied to `data/backups/`, then migrations and the update hook run.

## In the console

```bash
php system/bin/console module:list                       # what the system knows about modules
php system/bin/console module:install vendor/module       # install (--demo — with demo data)
php system/bin/console module:install --from=archive.zip  # install or update from an archive
php system/bin/console module:enable vendor/module        # enable again
php system/bin/console module:disable vendor/module       # disable, keeping data
php system/bin/console module:update vendor/module        # after replacing files
php system/bin/console module:uninstall vendor/module     # remove from the site, keep data
php system/bin/console module:uninstall vendor/module --purge   # remove and delete data
```

Installation, enabling and updating automatically finish declaration synchronization and call the module update hook. Finalization runs in a separate PHP process with a new DI container that knows the module's services. These operations use the same lock as `system:update`.

If finalization fails, the operation reports an error and the module remains in an unfinished state. Other modules continue to work. After fixing the cause, run `php system/bin/console system:update`.
Updating a disabled module applies its migrations; synchronization and the hook run when it is enabled.

## What each action means

| Action | What happens to files | What happens to data |
| --- | --- | --- |
| Installation | stay in place | migrations run and the module's `install()` runs |
| Disabling | stay in place | tables and data are untouched; the module is simply not loaded |
| Updating | already replaced | new migrations and the update hook run |
| Removal | **stay in place** | tables and permissions remain |
| Removal with cleanup | stay in place | migrations are rolled back and permissions removed (with a backup in `data/backups/`) |

Files are never deleted: composer, an archive or a person brought them in, and the same party removes them. `composer remove` warns that data will remain and suggests running `module:uninstall --purge` first.

## What cannot be disabled

* **a system module** (the admin panel) — otherwise there would be no way to enable it again;
* **a module required by another enabled module** — the system names the module that depends on it. Disable those modules first, then this one. Enable them in the reverse order.

Removing a module is stricter: a disabled dependent module prevents it too, because its tables and data are still on the site.

If such a module is disabled by editing the configuration, the system keeps it loaded and reports this in the module list.

## If a module breaks the site

The `config/constants.php` file has this constant:

```php
const MODULES_SAFE_MODE = false;
```

Set it to `true`. Only modules shipped with the CMS will load; all additionally installed modules will be skipped. The site and admin panel will continue to work, so you can remove the module and then turn safe mode off again.

The installed module list is stored in `config/autoload/modules.local.php`. The system generates this file, but you can edit it by hand to restore a site when the panel is unavailable. Note that writing to the file only marks a module as installed; it does not run migrations. The usual way is the `module:install` command.
