# AGENTS.md

This is a site running JohnCMS. You are working on the site, not on the CMS.

If `AGENTS.local.md` exists, read it: it holds the notes about this particular site. Write such
notes there, not here: an update of the CMS replaces this file.

## The main rule: do not edit the core

An update of the CMS overwrites these files, and a change made in them is lost:

* `system/`, `modules/johncms/`, `themes/default/`, `vendor/`, `docs/`
* `public/index.php`, `public/install/`, `public/build/`, `public/themes/default/`
* `config/constants.php`, `config/routes.php`, every `config/**/*.global.php`
* `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `vite.config.js` in the root

Read them as much as you need: they show how things are done. Put your code elsewhere.
`public/modules/` is generated from the modules, so do not edit it either.

## Where to solve a task

| Task | Where | Read first |
| --- | --- | --- |
| A new feature, page, table, command | a module of your own, `modules/<vendor>/<module>/` | `docs/en/modules/creating-a-module.md`, `docs/en/modules/structure.md` |
| Another look of a page, a layout or a letter | a theme of your own: copy only the template you change to `themes/<theme>/templates/` | `docs/en/themes/creating-a-theme.md`, `docs/en/basics/email-templates.md` |
| Styles and scripts | the sources of your theme, then `npm run build` | `docs/en/themes/customizing-styles.md` |
| Another behaviour of a service of the core or of a shipped module | replace the service in `config/services.local.php` with a class from your module | `config/services.local.php.example` |
| A setting | `config/autoload/<name>.local.php` with only the changed keys, or the admin panel | `docs/en/basics/configuration.md` |
| Structured content: catalogues, lists, directories | the Collections module, often without any code | `docs/en/modules/collections.md` |
| A block on the homepage | a provider in your module | `docs/en/modules/homepage-block-provider.md` |
| A page or a menu item of the admin panel, permissions | your module | `docs/en/modules/routing.md`, `docs/en/modules/permissions.md`, `docs/en/modules/admin-dashboard.md` |
| Sign-in with another service, another captcha | a provider in your module | `docs/en/modules/login-provider.md`, `docs/en/modules/captcha-provider.md` |
| Comments on your objects, sitemap, notifications | a provider in your module | `docs/en/modules/comment-subject.md`, `docs/en/modules/sitemap-provider.md`, `docs/en/modules/system-notification-provider.md` |
| A change of the database | a migration of your module; do not alter tables of the core | `docs/en/database/migrations.md` |
| A scheduled job | a command in your module | `docs/en/console/scheduler.md` |
| A button on the maintenance page, long work after a system update | a command in your module | `docs/en/console/maintenance-tasks.md` |

The rest of the documentation is listed in `docs/en/SUMMARY.md`. It describes the installed
version. Trust it and the code over what you remember: earlier versions of JohnCMS worked
differently.

## When it seems impossible without the core

1. Look for the extension point again: the table above, `docs/en/SUMMARY.md`, the interfaces in
   `system/src/` and how the shipped modules use them.
2. If there is none, stop and tell the owner of the site what is missing. Offer to describe it in an
   issue at https://github.com/johncms/johncms/issues, so that the CMS gets it.
3. Edit the core only when the owner has agreed to that very change, knowing that an update will
   remove it. Keep it minimal and record it in `CORE-CHANGES.md` in the root: the file, the reason
   and the diff, so that it can be repeated after an update.

A bug of the core is reported the same way. Do not work around it silently.

## Rules for the code

* PHP 8.4, `declare(strict_types=1);`, constructor injection. Register the classes of a module in
  its `config/services.php`.
* Use a vendor name of your own. The namespace `Johncms\Modules\` and the directory
  `modules/johncms/` belong to the CMS.
* Declare the namespace of a module in its `module.php`, never in the root `composer.json`.
* Escape on output, not on input. Twig escapes by itself: use `|raw` only for HTML that went
  through the sanitizer (`docs/en/basics/html-sanitizer.md`).
* Protect every form with a CSRF token (`docs/en/basics/csrf.md`) and check permissions on the
  server.
* Never print or commit `config/autoload/*.local.php`: they hold passwords. Do not delete `data/`
  or `public/upload/`: they hold the files of the users.

## Commands

Run from the root of the site:

```bash
php system/bin/console cache:clear                      # after changing services, routes or configuration
php system/bin/console module:list                      # what the site knows of its modules
php system/bin/console module:install <vendor>/<module> # a new module: runs its migrations
php system/bin/console make:migration <alias> <name>    # an empty migration in a module
php system/bin/console migrate --dry-run                # what would change in the database
php system/bin/console migrate
php system/bin/console router:list
php system/bin/console twig:lint
```

The container of services is cached (`CACHE_CONTAINER` in `config/constants.php`), so a new service
is not seen until `cache:clear`. Errors are written to `data/logs/`.

To look at a value, use `dump()` or `dd()` in PHP: every visitor sees the output, whatever `DEBUG`
says. `{{ dump() }}` in a template works only with `DEBUG` on and breaks the page otherwise. Remove
all of them, and set `DEBUG` back to `false`, before you finish (`docs/en/basics/troubleshooting.md`).

Before you finish: clear the cache, run `twig:lint` if you touched a template, open the changed page,
and check that no file from the list above has changed.

After an update of the CMS a theme with its own sources has to be built again (`npm install` and
`npm run build`), since the update replaces `public/build/`.
