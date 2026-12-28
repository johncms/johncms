---
description: Upgrade JohnCMS from 9.9 to 10.0 step by step — backup, PHP 8.4, moving files to public, updating the database and moving access rights.
source: fdbb1f31e7
---

# How to upgrade JohnCMS from 9.9 to 10.0

::: warning
You can upgrade to 10.0 **only from version 9.9**. If you have 9.8, first [upgrade to 9.9](https://johncms.com/docs/9.9/nachalo-raboty/obnovlenie-s-versii-9.8) (in Russian), then return here.
:::

## What you need

* PHP 8.4.1 or later and the extensions from the [requirements](installation.md). Version 9.9 also ran on PHP 8.2.
* MySQL 5.7 or later, or MariaDB 10.2 or later.
* The console (SSH), if you have it. Without it, [a page in the browser](#without-the-console) updates the database.
* A way to change the site root. If you cannot change it, there is [a fallback for Apache](#if-you-cannot-change-the-site-root).

Your own themes and modules for 9.9 will not work without changes: [themes](#templates-have-moved-to-twig) have to be rewritten in Twig, and [modules](#modules-have-moved-into-vendor-directories) moved into a vendor directory. Upgrade a copy of the site first and check them there.

## Upgrade steps

Run the commands from the site directory. Without the console, do the same over FTP or in the file manager of your hosting. Until you reach the end, the site will be unavailable or show errors.

### 1. Make a backup

Save the database and all the files of the site, including the `upload` directory. The only way to undo the upgrade is to restore the backup.

### 2. Remove the old code and unpack the new version

Remove the 9.9 files that 10.0 does not have or keeps elsewhere. Do not touch the `config` and `upload` directories. If you added files of your own to `assets`, such as smileys, save them first: you will need them later in `public/assets`. Put the folders of smileys into `public/assets/emoticons` before you run `system:update`: it moves each of them to the catalogue of smilies once.

```bash
rm -rf assets install system index.php favicon.ico data/cache/*
rm -rf modules/admin modules/album modules/collections modules/community modules/consent \
       modules/contacts modules/downloads modules/forum modules/guestbook modules/help \
       modules/homepage modules/language modules/library modules/login modules/mail \
       modules/news modules/notifications modules/online modules/profile modules/redirect \
       modules/registration
```

Then unpack the 10.0 archive into the site directory, replacing the files. The settings in `config/autoload/*.local.php` are kept: the archive has no such files.

### 3. Move the uploaded files to `public/upload`

```bash
cp -a upload/. public/upload/
```

::: danger
Do this **before updating the database**: otherwise the attachments of private messages are lost. If the files have not been moved, the update does not start and names some of the missing ones.
:::

Remove the old `upload` directory once you are sure that the files open on the site.

If you changed `robots.txt` or `.htaccess`, move your rules to `public/robots.txt` and `public/.htaccess`.

### 4. Switch PHP and the site root

Select PHP 8.4.1 or later for the site and set the site root to the `public` directory: [how to do it](#how-to-change-the-site-root). Check that the console uses the same version:

```bash
php -v
```

### 5. Update the database

#### In the console

```bash
php system/bin/console system:update
php system/bin/console album:migrate-files
```

The first command updates the database, turns positions into roles, and moves news and private messages. The second takes album photos out of public access. If `system:update` stops with an error, fix the cause and run it again.

#### Without the console

1. Open **your.site/install/update.php**.
2. The page shows a file name. Create an empty file with this name in the `data` directory: this confirms that the site is yours. Click “I have created the file”.
3. Click “Update the site” and wait for the report. If the page stops responding, wait a few minutes and open it again: the update continues.
4. Log in to the admin panel and open the **System update** page (`/admin/update`). If the albums have old photos, it offers to move them to private storage: click “Run”.

::: tip
If the site is large and the hosting cuts long requests short, create a one-off cron job in the hosting panel with the command `php /path/to/site/system/bin/console system:update`. Delete it once it has run. The job needs PHP 8.4.1 or later.
:::

### 6. Check the site

* Log in again: old sessions do not work after the upgrade.
* Open the home page, forum, news, downloads and albums, and check pictures and attachments.
* Open `/admin/roles` and make sure that administrators and moderators have the right roles.
* Look at “System → Diagnostics” in the admin panel.
* Check that cron runs `schedule:run` every minute: without it no email is sent. See [Task scheduler](../console/scheduler.md).
* Delete the `public/install` directory.

When you have checked everything, you can remove what is left of the old access system. This command cannot be undone:

```bash
php system/bin/console auth:drop-legacy-columns
```

The rest of this page describes in detail what has changed in 10.0.

## Main change: the site root has moved to `public/`

The JohnCMS root directory used to be the document root. This meant that `config/`, `system/`, `vendor/` and the `.env` file were accessible by direct URL; only `.htaccess` rules prevented them from being read.

Now only the **`public/`** directory is available over HTTP. Code, configuration and templates remain in the root and are no longer served by the web server.

**Page and file URLs have not changed.** The structure inside `public/` mirrors the previous one, so `/themes/default/assets/css/app.css`, `/upload/...` and `/install/` are available at the same URLs as before.

### How to change the site root

* **Regular hosting with a control panel.** Find the “Site root directory” (or “Document root”) field in the site settings and set it to the `public` directory inside the site directory. For example, change `/var/www/mysite` to `/var/www/mysite/public`.
* **Nginx.** Change the `root` directive in the server configuration:

  ```nginx
  server {
      # was: root /var/www/mysite;
      root /var/www/mysite/public;
      index index.php;
  }
  ```

* **Apache.** Change `DocumentRoot` in the virtual host configuration:

  ```apache
  DocumentRoot /var/www/mysite/public
  <Directory /var/www/mysite/public>
      AllowOverride All
      Require all granted
  </Directory>
  ```

After changing the root, restart **php-fpm** (or the web server if PHP runs as an Apache module). PHP caches file paths (the realpath cache), and without a restart the site may continue looking for files at their old paths. The name of the service depends on the system and the PHP version, for example:

```bash
sudo systemctl restart php8.4-fpm
```

::: danger
If you do not set the site root to `public/`, the site will stop opening: there is no longer an `index.php` file in the root directory.
:::

### If you cannot change the site root

Some low-cost hosting providers do not let you change the site root directory. For these cases, JohnCMS includes an `.htaccess` file in its root that redirects all requests to `public/` and blocks access to code directories. It takes effect automatically, and the site continues to work.

::: warning
This is a fallback, not a full replacement. The code remains inside the web tree, and protection relies on `.htaccess` rules. It works **only on Apache**. If you use nginx, the only option is to set the site root to `public/`.
:::

### What this means for theme authors

A theme is now split between two locations:

* source files and page templates remain in the root: `themes/<your theme>/src/` and `themes/<your theme>/templates/`;
* built styles, scripts and images have moved to `public/themes/<your theme>/assets/`.

The build system has changed from webpack to Vite. The theme declares its own entry points in the `entries` section of its `theme.php` manifest. `vite.config.js` collects them from the manifests of all installed themes, so you do not need to edit the build configuration. Built files go to `public/build/`, and the template includes them with `{{ vite('public') }}`. The system uses the same `entries` section to determine which file to include. Images, fonts and other static files remain in `public/themes/<your theme>/assets/`, and the `asset()` function works in templates as before.

## Templates have moved to Twig

::: danger
This is a breaking change for third-party themes: `.phtml` templates no longer work, and the Plates engine has been removed from the system.
:::

All engine templates are now written in [Twig](https://twig.symfony.com/) and use the `.twig` extension. If you have your own theme, rewrite its templates. The main changes are:

* **Extending a layout.** Instead of `$this->layout('system::layout/default')`, a page uses `{% extends '@theme/layouts/default.twig' %}` and puts its content in `{% block content %}…{% endblock %}`.
* **Template names.** Use `@module/public/file.twig` instead of `module::file`. Namespaces are `@theme` for theme templates, `@admin` for admin panel markup and `@module_name` for module templates.
* **Outputting data.** Use `{{ value }}` instead of `<?= $this->e($value) ?>`. Twig escapes everything it prints, so manual escaping is not needed. If a value is ready-made markup, PHP passes it as `Twig\Markup` and it is output as is; the `|raw` filter is needed only rarely.
* **Module template locations.** Public pages are in `templates/public`, and admin pages are in `templates/admin`, so the path in a theme is longer too: `themes/<your theme>/templates/homepage/public/index.twig`.
* **Email templates** moved from `templates/system/mail/` to `templates/emails/`; system pages (action results and 403 and 404 errors) moved to `templates/pages/`, and shared blocks to `templates/components/`.

An example theme consisting of one file is in `themes/example`. Enable it in the settings and open the home page to see how the theme works.

## Upgrade scripts for older versions have been removed

One-off upgrade scripts for versions below 9.9, data converters and scripts for installing 9.9 modules (`install_collections.php`, `install_consent.php`, `install_contacts.php`, `update_counters_cookie_consent.php`) have been removed from the `install` directory. It now contains only the web installer.

If you are upgrading from a version below 9.9, these scripts and their instructions remain in the `9.x` branch and the [9.9 documentation](https://johncms.com/docs/9.9/) (in Russian). Run them **before** upgrading to 10.0.

## Modules have moved into vendor directories

Module paths changed from `modules/<module>/` to `modules/<vendor>/<module>/`. Everything shipped with the CMS is now in `modules/johncms/`, such as `modules/johncms/forum/` and `modules/johncms/news/`. Each module has its own namespace, so two authors can release modules with the same name without conflicts.

After unpacking the new version, remove the old module directories:

```bash
rm -rf modules/admin modules/album modules/collections modules/community modules/consent \
       modules/contacts modules/downloads modules/forum modules/guestbook modules/help \
       modules/homepage modules/language modules/library modules/login modules/mail \
       modules/news modules/notifications modules/online modules/profile modules/redirect \
       modules/registration
```

The system does not load them because it searches for modules only two levels deep, but leftover directories take up space and cause confusion when working over FTP.

Module names have not changed: the template namespace (`@forum/...`), translation domain (`d__('forum', ...)`) and migration source (`migrate --source=forum`) remain the same. The vendor affects only where files are stored. The only exception is login and registration, described in the next section.

If you have your own modules, move them into a directory named for your vendor, such as `modules/mysite/mymodule/`, and update four things:

1. Add a `module.php` manifest to the module root. Without it, the directory is no longer considered a module. Its key must match the path (`mysite/mymodule`), and its alias must match the old module name used by its migrations and translations.
2. Declare the namespace in the manifest with `'autoload' => ['psr-4' => ['Mysite\\MyModule\\' => 'src/']]` and remove your module from the root `composer.json`. That file belongs to the CMS distribution and is overwritten during upgrades.
3. Update paths in the module such as `MODULES_PATH . '<module>/...'` (now `MODULES_PATH . 'mysite/<module>/...'`), or preferably replace them with paths relative to the file (`dirname(__DIR__)`).
4. Move the routes from `config/routes.local.php` to `config/routes.php` inside the module: `config/routes.local.php` is no longer read.

Then install the module: `php system/bin/console module:install mysite/mymodule`. See [Creating a module](../modules/creating-a-module.md) for details.

## Login and registration are one `auth` module

The `login` and `registration` modules have been combined in `modules/johncms/auth/`. Both were thin layers of screens over the authentication core (`system/src/Auth/`): they had no tables of their own, and login and registration are one flow for the same visitor, with screens that link to each other.

Login and registration URLs have not changed: `/login`, `/logout`, `/registration` and `/registration/confirm-email` work as before. The way to disable registration has not changed either: it is still controlled by the `registration.register` permission for the `guest` role, not by disabling a module.

Two screens have also moved to `auth` from the profile module. They were opened by visitors who were not signed in, using a code from an email:

| Was | Now |
| --- | --- |
| `/profile/password-recovery` | `/password-recovery` |
| `/profile/password-recovery/set/{id}/{code}` | `/password-recovery/{id}/{code}` |
| `/profile/confirm-email/{id}/{code}` | `/confirm-email/{id}/{code}` |

The old URLs issue permanent redirects (301) to the new ones. Links in emails already sent continue to work until their codes expire. The redirects are declared in `auth`, so they remain available even if the profile module is disabled.

The module's names in code have changed:

| Was | Now |
| --- | --- |
| `@login/...`, `@registration/...` | `@auth/...` |
| `d__('registration', ...)` | `d__('auth', ...)` |
| `Johncms\Modules\Login\...`, `Johncms\Modules\Registration\...` | `Johncms\Modules\Auth\...` |

Login screen strings used to be in the system translation domain, and password recovery strings were in the `profile` domain. They are all now in the `auth` domain, together with registration strings.

Two methods have also moved out of the profile repository along with the screens: `ProfileUserRepositoryInterface::findByNameLat()` and `::confirmNewEmail()`. Only password recovery and email confirmation used them. They are now in `Johncms\Modules\Auth\Domain\Repository\AuthUserRepositoryInterface`.

If your site was already running an early 10.0 build, remove the `johncms/login` and `johncms/registration` lines from `config/autoload/modules.local.php` after upgrading. Otherwise, the panel will show them as “broken”: the entries remain, but the files are gone.

## Dependencies have moved to `vendor/`

Composer dependencies that used to be in `system/vendor` are now installed in the standard `vendor/` directory in the root. The release archive already includes them, so there is nothing to install. If you deploy the site from git, remove the `system/vendor` directory and run `composer install`.

## The database is updated with one command

Database schema changes are described by migrations and applied with one command:

```bash
php system/bin/console system:update
```

The command applies pending migrations, synchronizes roles and other declarations, runs module update hooks and clears the cache. It is safe to run again. The old `auth:upgrade-schema` and `mail:upgrade-schema` commands have been removed; `migrate` now does their work.

When upgrading from 9.9 without the console, open [the update page](#without-the-console): nobody can open the admin panel before the update. You can finish later updates from the panel: the **System update** page (`/admin/update`) runs the same command with one button and does not need cron. Until the update is complete, the admin panel reminds you on every page.

::: warning
Back up the database before upgrading. MySQL does not roll back schema changes, so an interrupted upgrade cannot be reverted automatically.
:::

See [Database migrations](../database/migrations.md) for details.

## Access rights: positions have become roles

The numeric `users.rights` field (0 for a user, 3 for a forum moderator, 9 for a supervisor) and module access settings (`mod_forum`, `mod_guest`, `mod_lib`, `mod_down`, `mod_reg`, `active`) have been replaced by roles and permissions. See [Permissions](../modules/permissions.md) for details for module authors.

`system:update` creates built-in roles, assigns each staff member the role matching their previous position, and converts `mod_*` settings into role permissions. This happens once, while no account has a role: later updates do not change what you set up in the panel. To repeat it by hand, use the `auth:migrate-legacy-access` command; with `--reset` it also reassigns roles to those who already have them.

Next, open `/admin/roles` and check that the roles look as expected. The site is already running. Once you are satisfied, remove what remains of the old system:

```bash
php system/bin/console auth:drop-legacy-columns
```

This command permanently deletes data and refuses to run while any user still has an old position and no role. It is a separate step by design: a person, not an automatic update, decides when to discard the old columns.

::: info
After upgrading the CMS, run `system:update`: it applies migrations, synchronizes declarations (including roles and permissions), runs update hooks for loaded modules, checks declarations and clears the cache. It replaces `auth:sync-roles`. It is safe to run again; concurrent runs are rejected. If an error occurs, the output identifies the stage and module.

The command is available in the console and on the “System update” page (`/admin/update`). Until the update is complete, the admin panel shows a warning, even if no migrations are pending. The `auth:drop-legacy-columns` command is run separately.
:::

The “Access” screen (`/admin/modules-access`) has been removed. Configure who can open and write in a module in `/admin/roles`. Registration moderation has moved to the settings, the “Registration and sign-in” tab (`/admin/settings/sign-in`), and the comment switches of the library, the downloads and the albums to the settings of these modules in the admin panel: `/admin/library/settings`, `/admin/downloads/settings` and `/admin/album/settings`.

## IP bans and “Antispy” have been removed

IP bans have been removed along with the `cms_ban_ip` table: `migrate` deletes it and its bans are lost. It supported only IPv4, so visitors using IPv6 could bypass every ban, and thousands of mobile subscribers could share one address. Ban accounts to stop people and use anti-flood protection to stop request floods. To block an address or subnet, configure the web server, fail2ban or a CDN before the request reaches PHP.

“Antispy” (`/admin/file-integrity`) has also been removed. It did not detect new files, which is how malicious scripts are usually planted. Use `git status` to see file changes and the hosting provider's antivirus to find malicious code.

## Email: a message is no longer lost when sending fails

An email that failed to send used to be marked as sent and lost. It now remains in the queue and is retried, and the reason for the failure is saved. `migrate` adds the required columns to the `email_messages` table; no separate command is needed.

The mail settings now include a `dsn` parameter, a symfony/mailer connection string that provides access to all its transports, including providers with their own API. The old `transport` and `options` settings continue to work. See [Sending email](../basics/sending-email.md) for details.

## Image processing: a new service replaces Intervention Image

The image processing library has been upgraded from version 2 to version 4, and the CMS code no longer calls it directly. It now injects its own `Johncms\Image\ImageProcessorInterface` service.

**You do not need to do anything for the site** beyond running `composer install`. This change affects third-party module authors: the `Intervention\Image\ImageManager` service is no longer in the container, so a module that requests it will not work.

Before:

```php
$this->imageManager->make($file->tmpPath)
    ->resize(400, 300, static function ($constraint): void {
        $constraint->aspectRatio();
        $constraint->upsize();
    })
    ->save($target, 100, 'jpg');
```

After:

```php
$this->imageProcessor->saveScaledDown($file->tmpPath, $target, 400, 300);
```

See [Image processing](../basics/images.md) for details.

Saving behavior has changed too: photos from phones are now rotated according to EXIF data (they used to be saved sideways), and metadata is removed from the saved file. Public files no longer contain GPS coordinates for the place where a photo was taken.

## Files are stored on disks

Filesystem operations now use one interface, `Johncms\Storage\StorageInterface`. Modules no longer build paths with `UPLOAD_PATH` or create directories themselves; the disk handles this, and configuration determines which disk is used. S3-compatible object storage is now supported.

Changes for module authors:

| Was | Now |
|---|---|
| `di(Johncms\Files\Filesystem::class)->storage('local')` | Inject `Johncms\Storage\StorageInterface` through the constructor |
| `Johncms\Files\FileStorage` | `Johncms\Files\FileStore` |
| `$storage->saveFromRequest($request, 'upload', 'my_module')` | `$files->storeUpload($uploadedFileDTO, 'my_module')` |
| `Johncms\Files\Models\File` | `Johncms\Files\StoredFileDTO` (the model is no longer exposed) |
| `UPLOAD_PATH . 'my_module/' . $name` | `$storage->store('my_module/' . $name, $contents)` |
| `League\Flysystem\FilesystemException` | `Johncms\Storage\StorageException` |

The format of `config/autoload/filesystem.global.php` has also changed: `storages` with `type` and `root_dir` keys have been replaced by `disks` with `driver`, `root`, `url`, `visibility` and `permissions` keys. This file ships with the CMS and is updated with it; keep your settings in `filesystem.local.php`.

See [File storage](../basics/storage.md) and [Uploaded files](../basics/files.md) for details.

### Move album photos to a private disk

After updating the database, open the “System update” page (`/admin/update`), which offers to move the photos, or run this command:

```bash
php system/bin/console album:migrate-files
```

New photos are written to the `albums` disk immediately. By default, it is outside `public/`. For S3, configure a separate private bucket without public access or a `url` in `filesystem.local.php`. A prefix in a public bucket does not restrict access to old URLs.

Run the migration immediately after upgrading. Until old copies are deleted, their direct URLs, including files in private and password-protected albums, remain valid. Albums can be opened and photos uploaded while migration runs. Running it again continues the migration and removes any remaining old copies.

The report lists photos without files, cases where a thumbnail was moved instead of the original, and disk errors separately. If only database records without files remain, the storage diagnostic passes. Check the result under “System → Diagnostics” and fix any disk errors. The command lists files missing from the database. To delete only those files, run it with `--delete-orphans` after checking the list.

::: info
Permissions for uploaded files are now set explicitly from the disk configuration. Previously, the file mode was determined by the server's `umask`. With a restrictive `umask`, an uploaded file could be unreadable by the web server: the image uploaded but would not open. This affects new files only, not files already stored.
:::

## CAPTCHA is selected in settings

There used to be one CAPTCHA: each module created an image with `mobicms/captcha`, stored the code in the session under the `code` key and rendered the input field itself. Now `Johncms\Captcha\CaptchaManager` sits between the form and validation, and the CAPTCHA is selected in the admin panel under **System → CAPTCHA**. The distribution includes an image with a code, hCaptcha, Yandex SmartCaptcha and Google reCAPTCHA v3. The three services need only keys and no additional packages.

Changes for module authors:

| Was | Now |
|---|---|
| `new Mobicms\Captcha\Code()` and `new Mobicms\Captcha\Image($code)` in a controller | `$captcha->challenge('form_name')` |
| `$session->set('code', ...)` and `$session->remove('code')` | Nothing; validation clears the response itself |
| `$request->body('code')` | `$request->body($captcha->fieldName())` |
| `<img src="{{ captcha }}">` and a custom input field in a template | `{% include '@theme/components/captcha.twig' %}` |
| `Johncms\Auth\Authentication\LoginCaptcha` | `CaptchaManager` with the `login` scope |

Two long-standing issues have also been fixed: codes are no longer stored under one session key for every form, so forms opened in separate tabs do not interfere with each other, and the same response cannot be submitted twice.

The `mobicms/captcha` library has been upgraded to 5.x and its API has changed: the `Code` class was removed, and the image creates its own code (`getCode()`, `getImage()`). If a module used the library directly, update it to use `CaptchaManager`.

See [CAPTCHA](../basics/captcha.md) and [Custom CAPTCHA provider](../modules/captcha-provider.md) for details.

## Image previews are served by routes instead of scripts

The `public/assets/modules/downloads/preview.php` and `public/assets/modules/forum/thumbinal.php` scripts have been removed. Regular controllers now generate previews, and the result is cached on disk in `data/cache/thumbnails`. Previously, the image was decoded and blurred again on **every** list display.

Preview URLs have changed:

| Was | Now |
|---|---|
| `/assets/modules/downloads/preview.php?img=<path>` | `/downloads/preview/{id}` — preview of the file itself |
| `/assets/modules/downloads/preview.php?img=<screenshot path>` | `/downloads/preview/{id}/{name}` — screenshot preview |
| `/assets/modules/forum/thumbinal.php?file=<name>` | `/forum/file-preview/{id}` |

The standard templates have been updated. Check only your own templates and modules if you inserted these URLs manually.

::: warning
The old scripts accepted an image path directly from the URL. A filename containing `../` could read any image on the disk, including files outside the uploads directory. The new routes accept only a record ID and build the path themselves, so a path cannot be supplied.
:::

## Links in posts are now direct

Old external links on the forum went through the `/redirect/?url=…` page. `system:update` writes
the direct addresses into the posts. In other texts
(comments, private messages, the library) such links become direct when displayed, and the database
does not change. The `/redirect/` page itself stays for links from other sites and for ads.

External links in visitors' texts get `rel="ugc nofollow noopener"`, so search engines do not treat
them as recommendations of the site. Links in the news stay ordinary.

## Old links to profiles

The addresses `/profile/?user=5`, `/profile/index.php?user=5` and `/users/profile.php?user=5` answer with a
permanent redirect (301) to `/profile/5/`, and those with `act=karma`, `ban`, `guestbook` or `activity` to
the matching page of the profile.

On nginx, requests for `.php` usually do not reach the CMS. Add before `location ~ \.php$`:

```nginx
location = /profile/index.php { rewrite ^ /index.php last; }
location = /users/profile.php { rewrite ^ /index.php last; }
```

To make the links in the forum posts lead straight to the new address, run once:

```bash
php system/bin/console forum:convert-profile-links --dry-run
php system/bin/console forum:convert-profile-links
```

The first command only counts the links. A link belongs to the site when it has no domain or has the one from
the site address setting; if the site used to have another name, add `--host=old-name.com`. Code examples and
links to other sites do not change.

## Private messages are migrated to conversations

Incoming and outgoing mail have been replaced by conversations: each correspondence is one stream with read markers and updates without a page reload. The old `/mail/incoming`, `/mail/outgoing` and `/mail/write/{id}` URLs redirect to the new ones.

`system:update` migrates 9.9 conversations and their attachments. There is no separate command. Until the mail module update is complete, mail reports that it is unavailable until the update finishes, so a new message cannot be inserted into the middle of the history being migrated. An interrupted migration resumes on the next `system:update` run without duplicates. The result appears in the update report.

What is migrated and how:

* System messages and messages marked as spam are not migrated. Messages to oneself and messages from deleted users are not migrated either.
* A message hidden by a user remains hidden for them. All incoming messages in a conversation up to the last message marked as read in 9.9 are considered read.
* Attachments are copied to the private `mail` disk, with their size and checksum verified. If a file is missing, the message is migrated without an attachment. Email subjects are not migrated; 9.9 did not show them in conversations.
* After all messages are migrated, the `public/upload/mail/` directory is deleted in full. It was in the site root, so any file in it could be opened directly without signing in. Files not linked to any migrated message are deleted too, including attachments to system messages, spam, messages from deleted users and messages deleted long ago. If permissions prevent deleting the directory, fix them and run the update again.

**Contacts have been removed.** Conversations are now the list of correspondents. During migration, only the block list remains; other contacts are deleted. The “Only contacts can write to me” setting now means “only people I already have a conversation with”; the 9.9 “friends only” setting works the same way. Someone added as a contact from a profile without sending a message can no longer write first. To let them write, send them a message.

**Attachment types.** New attachments are saved under their own names. Executables (`exe`, `msi`, `apk`, `jar` and similar) cannot be attached by default. Set allowed extensions with the `attachment_extensions` parameter in the `mail` section of `config/autoload/mail.local.php`.

After the update, check the migration with test accounts: the conversation list, history on both sides, unread count and download of a migrated attachment. If `public/upload/mail/` was also served through a CDN, clear its cache there.

::: warning
Before upgrading, back up the database and `public/upload/mail/` directory. The update deletes this directory, and its files can be restored only from a backup. Reverting also requires restoring a backup; messages written after the upgrade will be lost.
:::

## News is migrated to collections

Before upgrading, back up the **database and uploads directory**. After replacing the files, run `system:update`. This command also migrates news; no separate migration commands or manual ID changes are needed. Until the news and collections modules have been updated, public news displays a maintenance message and its collection cannot be populated. An incomplete update of other modules does not affect it. Until collection migrations have run, their own pages return 404 and their admin workspaces do not work; run the update first.

The migration preserves the section tree, source texts and metadata, activity and publication window, historical dates, authors, views, SEO, tags and links to existing files without copying them. Comments and votes remain in the news tables with new `item_id` values. Soft-deleted articles, deleted sections with their descendants and articles in those branches are not migrated; their discussions and remaining files are removed after migration. Shared files are kept until their last reference is removed.

Article codes and canonical URLs are preserved. A previous bug that looked up articles only by code has been fixed: identical codes in different sections now open their own articles. If canonical URLs conflict, the first ID keeps the code and the others receive the `-legacy-<ID>` suffix. Empty codes are generated from the title. An article whose display start was later than its end was never displayed in 9.9; it is migrated as hidden, without an end date. Replacements, such articles, zero MySQL dates and missing files are listed in the command report and application log; in the admin panel they appear in the update task output.

An error in the data phase rolls back that phase in full. The message identifies the old article or section and the reason: fix the record and run `system:update` again. If the migration has already been committed, another run continues cleanup without duplicating records. The old `news_articles`, `news_sections`, `news_search_index` tables and `article_id` column are removed in the same run. MySQL DDL cannot be rolled back as a whole; if a failure damages the schema, restore the backup and run the update again.

The “News” menu item now opens the collection workspace. The old CRUD URLs under `/admin/news` have been removed without redirects; home page and SEO settings remain at `/admin/news/settings` and are available from the owner's tab. Public Twig templates now receive prepared arrays with the old keys instead of Eloquent models. Add-ons that used `NewsArticle`, `NewsSection`, old repositories or `article_id` must be updated to use the collections API and `NewsReadServiceInterface`/`NewsDiscussionServiceInterface`.

## Downloads are managed in the admin panel

All management of the downloads has moved to the `/admin/downloads` section of the admin panel: the section tree, the file list with search and filters, the file page with screenshots and additional files, moving, deleting and accepting files, several at once included, scanning and recounting. The public part keeps browsing, downloading and uploading files; a moderator only sees a “Manage in the panel” link there.

Importing files by a link is gone, both a new file into a section and an additional file. Files are uploaded from the computer, or put into the folder of a section and found by a scan. Editing the ID3 tags of MP3 files in the admin panel is gone as well: the site still shows the tags, reading them from the file itself.

The old public URLs have been removed without redirects: they were forms, not pages for search engines. Among them are `/downloads/edit-file/{id}`, `/downloads/edit-screen/{id}`, `/downloads/additional-files/{id}`, `/downloads/move-file/{id}` and `/downloads/delete-file/{id}`.

The admin section opens to users who have both `admin.access` and `downloads.moderate`; the “Download moderator” role gets `admin.access` by default. Moving a file also requires `downloads.file.move`.

The downloads comments switch has moved from the system settings to `/admin/downloads/settings`; the value is stored under the same `mod_down_comm` key. That key used to switch the album comments as well; albums now have their own `mod_album_comm` key, enabled by default. If the downloads comments were switched off on your site, the album comments will be switched on after the upgrade: switch them off in `/admin/album/settings` if needed.

## The library is managed in the admin panel

Management of the library has moved to the `/admin/library` section of the admin panel: the article list with search, filters and sorting, the article form, and publishing, unpublishing, moving and deleting articles, one by one or several at once; the “Sections” tab holds the section tree with creating, editing, ordering and deleting. The moderation queue is the same article list with a filter: `/admin/library?status=awaiting`.

Moderators write and edit articles in the admin panel, where the section, address, publication, comments and number of readings are set. The public part keeps reading and a simple form for authors: members write into the sections open to them and edit their own articles. The buttons on the site that write or edit an article lead a moderator to the panel.

A section now has an “Address” field, its part of the address on the site. Renaming a section no longer changes its address: if you change the address by hand, the addresses of its subsections and articles change with it, and the old links stop working.

The old public URLs have been removed without redirects: `/library/premod`, the forms that created, edited, moved and deleted sections, and the deletion of an article and of its cover.

The admin section opens to users who have both `admin.access` and `library.moderate`; the “Library moderator” role gets `admin.access` by default. `library.moderate` alone is no longer enough to edit the articles of others either.

The library comments switch has moved from the system settings to `/admin/library/settings`; the value is stored under the same `mod_lib_comm` key. Before, it was saved but had no effect. Now, when it is off, articles take no new comments, and those already written stay. Check its value after the upgrade.

## The forum post counter counts visible posts

The number of posts in a profile, in the top list and on the card of a user (`users.postforum`) is
now the number of posts visible in the forum. It used to stay the same when posts were deleted with
their topic or several at once, and grew too high over time. A migration counts it anew for every
user.

After the update the number gets smaller for some users, and not only the top list shows it:

* voting for karma and photos takes a certain number of posts, so somebody may fall below the
  threshold;
* the cleanup of inactive users (`/admin/users/cleanup`) may offer those whose posts were deleted for
  good. It leaves alone those who still have hidden posts or topics.

## Chinese: two codes instead of `zh`

Chinese is now two languages, one per script: `zh-Hans` is simplified, `zh-Hant` is traditional. The former `zh` was traditional and became `zh-Hant`; its translations are kept.

If the site already ran an early 10.0 build with Chinese enabled, `system:update` carries over the choice of the users. The migration does not touch the settings of the site itself: in `config/autoload/system.local.php` replace the `'zh'` key in `lng_list` with `'zh-Hant'`, and the `'lng' => 'zh'` value too if Chinese was the default language. The same can be done in the admin panel by selecting Traditional Chinese again under "Languages".
