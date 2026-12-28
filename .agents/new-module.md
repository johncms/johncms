# New Module Scaffold

How to wire a new module with the layered architecture. For layer responsibilities and repository rules, read `.agents/architecture.md`.

## Where a module lives

Modules lie under a vendor directory: everything shipped with the CMS is
`modules/johncms/<module>/`, and a third-party module is `modules/<vendor>/<module>/`.

The **key** of a module is `vendor/name` — where it lies, and what it is called as a package. The
**alias** is the flat name everything that cannot hold a slash uses: the Twig namespace (`@news`),
the gettext domain (`d__('news', …)`) and the source of its migrations (`migrate --source=news`).
A module shipped with the CMS declares its name as the alias; one that declares none gets
`vendor.name`.

## Manifest

Every module carries `module.php` next to its `config/` — that is what makes a directory a module:

```php
<?php

declare(strict_types=1);

return [
    'key'   => 'johncms/<module>',
    'alias' => '<module>',
    'name'  => 'What to call it in an interface',
];
```

* `key` must match the directory the file lies in, or the module is refused with an error.
* `alias` may only hold lowercase letters, digits, dots, hyphens and underscores — never a slash.
  **It is fixed once released**: the journal of migrations is written under it. It must also be
  free: not held by another module, and not `system` or `theme`, which the CMS and the theme
  engine answer to. A module taking `system` would have its migrations merge into the history of
  the core, where a rollback undoes the schema of the site.
* `version` — omit it in a module shipped with the CMS; its version is the version of the CMS.
* `system` — `true` only for a module that must never be switched off (the admin panel).
* `autoload` — omit it in a module shipped with the CMS (see below).
* `assets` — the built styles and scripts the module ships:

  ```php
  'assets' => [
      // Directory inside the module. "public" by default.
      'source'  => 'public',
      // What every page of that area loads, relative to the source directory.
      'entries' => ['public' => ['js/blog.js', 'css/blog.css'], 'admin' => []],
  ],
  ```

  They are shipped **built**: there is no Vite on a site that only runs the CMS. Installing the
  module copies them to `public/modules/<alias>/`, switching it off takes them out again, and only
  files a browser loads are copied — a `.php` among them would be code the module put where anyone
  can run it.

  A template of the module addresses one file with `module_asset('blog', 'js/app.js')`; everything
  in `entries` is printed by the layout on its own.
* `requires` — what the module cannot run without:

  ```php
  'requires' => [
      'php'     => '^8.4',
      'johncms' => '^10.0',
      'modules' => ['johncms/forum' => '^10.0'],
  ],
  ```

  Constraints are Composer constraints, read by composer/semver. A module of the release declares
  no `php` and no `johncms` — it ships with the CMS — but **does** declare the modules whose
  services it is built against, because those can be switched off. Get that wrong and switching
  the other module off fails to compile the container instead of reporting a problem.

  A module whose requirement is not met is not loaded, and neither is anything built on it. The
  exception is a module a **system** module needs: it stays loaded, and the listing says who is
  holding it — obeying a configuration that takes the admin panel down would leave nobody able to
  put it back.

## Directory Structure

```
modules/johncms/<module>/
├── module.php       manifest: key, alias, name
├── config/          services.php, routes.php
├── locale/          the gettext domain of the module
├── migrations/      its tables — see .agents/migrations.md
├── templates/       public/ and admin/
└── src/
    ├── Application/{Controllers,UseCases,DTO,Services,Middlewares}
    ├── Domain/{Models,Repository,Entities,Enums}
    └── Infrastructure/Persistence/Repository
```

Tables are described by migrations and nowhere else — `src/Install/Installer.php` creates none.
What it does have is four hooks around them, every one of which must be safe to run twice:

| | when |
|---|---|
| `install()` | after the migrations of a fresh installation: settings, reference data, directories |
| `update(string $from, string $to)` | after the migrations of an update |
| `uninstall()` | while the module is still loaded, before it is taken off the site: uploaded files, rows in tables of the core, its own settings |
| `installDemoData()` | when the installer of the site was asked for demo data |

## Publishing a module

A module distributed to other sites is an ordinary Composer package with one line that matters:

```json
{
    "name": "vasya/blog",
    "type": "johncms-module",
    "require": { "php": "^8.4" },
    "autoload": { "psr-4": { "Vasya\\Blog\\": "src/" } }
}
```

`composer require vasya/blog` puts it in `vendor/vasya/blog`, and the CMS finds it there — the
Composer runtime is asked which packages of that type are installed, so no plugin is needed and
nothing moves the files. Composer then prints what to run next; installing is still a separate
step, because that is what runs the migrations.

The package also carries `module.php`. Its `key` must match the package name, and both `composer.json`
and the manifest declare the same PSR-4 prefix: Composer registers it for the package in vendor/,
the manifest for a copy unpacked into `modules/` from an archive.

## Lifecycle

```bash
php system/bin/console module:install --from=<archive.zip>   # unpack and install, or update
php system/bin/console module:install <vendor>/<name> [--demo]
php system/bin/console module:enable|disable <vendor>/<name>
php system/bin/console module:update <vendor>/<name>     # after its files were replaced
php system/bin/console module:uninstall <vendor>/<name> [--purge]
```

An archive holds one directory with a `module.php` inside it; where the module ends up is
decided by the key in that manifest, not by the name of the directory. It is unpacked into
`data/tmp/`, never straight into `modules/`, and a previous version is moved into `data/backups/`
before the new one takes its place. An archive of a module the site already has is treated as an
update.

Installing runs the migrations of the module, then `install()`. An installation that stops in
between — a migration that fails, a request that times out — leaves the module recorded but **not
loaded**: its migrations are still a source, so the job can be finished, while its services and
routes stay out of the site. Running `module:install` again is what finishes it; `module:uninstall`
is the way out when it cannot be finished.

Uninstalling runs `uninstall()` and forgets the module, **keeping its tables** — `--purge` is what
actually undoes the migrations and deletes the data, and it refuses outright if any migration of
the module never said how to be undone.

Switching off is not uninstalling: the tables stay, and so does the module in `migrate:status`.
What cannot be switched off is a system module, or one another installed module requires.

## A section in the admin panel

Declare the routes of the section `->adminArea()` — on the group, or on the route:

```php
$admin = $router->group('', function (RouteCollection $r): void {
    $r->get('/admin/blog', [BlogAdminController::class, 'index'])->name('blog.admin.index');
});
$admin->permission(BlogPermissions::MANAGE)->adminArea();
```

That is what gives the page the translations the panel layout and its menu are written in, plus
the first link of the navigation chain. Without it the page renders, and the whole menu comes out
in the source English — which is exactly what the news section did until this existed.

Group settings do **not** propagate into a nested group: a group inside a group declares its own
`->adminArea()`, the same way it declares its own middleware.

`->adminArea()` is also the gate of the panel: the kernel asks `admin.access` of the page on top of
its own permission. `admin.access` only lets a visitor in — the dashboard, their notifications —
and every screen asks a permission of its own, so always declare one (`->permission(...)`) and
never rely on the entrance alone. That is what lets the moderator of one module hold
`admin.access`. Do not add an access middleware of your own for the panel.

## Getting into the menus

A module that nobody can find is a module nobody uses, and both menus are templates of the theme.
So a module declares its lines and the theme draws them — implement `MenuItemProviderInterface`,
the container tags it:

```php
final class BlogMenu implements MenuItemProviderInterface
{
    public function menuItems(): iterable
    {
        return [
            new MenuItem(MenuArea::Main, d__('blog', 'Blog'), '/blog/', icon: 'book', weight: 50),
            new MenuItem(MenuArea::Admin, d__('blog', 'Blog'), '/admin/blog', permission: 'blog.manage'),
        ];
    }
}
```

* The title is already translated — the menu is drawn long after the domain of the page was decided.
* `permission` filters the line: an item the visitor may not open never reaches the template.
* `icon` is an id in the sprite of the theme (`book`), or the address of an image the module ships
  (`/modules/blog/img/icon.svg`).
* `weight` orders them: lighter floats up, equal weights fall back to the title.

**Permissions.** Installation and enabling finish with a fresh PHP process, so the updated
container includes the module providers and synchronizes their permissions automatically.
Run `system:update` to retry a failed completion. `--purge` takes them back out of every role, after writing what it
removes to `data/backups/permissions-<vendor>-<name>-<date>.json`; a plain uninstall keeps them,
the same way it keeps the tables.

**Create subdirectories on demand, not all upfront.** Only the three top-level folders (`Application`, `Domain`, `Infrastructure`) must exist immediately. Create each nested folder (`Controllers`, `UseCases`, `DTO`, `Repository`, …) only when its first class appears.

### Empty `src/` subdirectories

Create the three top-level folders immediately even if they are empty:

```bash
mkdir -p modules/johncms/<name>/src/Application modules/johncms/<name>/src/Domain modules/johncms/<name>/src/Infrastructure
```

Empty directories are not tracked by git, but they must exist on disk — otherwise Symfony DI will fail when loading `services.php`.

## Autoload

A module of the release goes in the root `composer.json`, where Composer can build it into an
optimised classmap:

```json
"Johncms\\Modules\\<Module>\\": "modules/johncms/<module>/src/"
```

```bash
docker compose exec -T php-fpm composer dump-autoload
```

A module installed into a site cannot go there — the root `composer.json` belongs to the release,
and an upgrade would overwrite it. Such a module declares what to load in its own manifest, and
`ModuleAutoloader` registers it at boot:

```php
'autoload' => [
    'psr-4' => ['Vendor\\Module\\' => 'src/'],
    // Only if the package brings dependencies of its own.
    'files' => ['vendor/autoload.php'],
],
```

Its classes are registered while the module is switched on and disappear when it is switched off —
which is what makes switching one off mean anything.

## Services Configuration

`config/services.php`:

```php
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->load(
        'Johncms\\Modules\\<Module>\\Application\\',
        dirname(__DIR__) . '/src/Application'
    )
        // Add ->exclude([...]) for DTO and Exceptions directories only when they exist
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(ContactRepositoryInterface::class, EloquentContactRepository::class)->public();
};
```

Paths are relative to the file (`dirname(__DIR__)` is the module directory), never
`MODULES_PATH . '<vendor>/<module>'`: a module Composer installed stays in `vendor/`, and an
absolute path built from the modules directory would point at nothing.

`autoconfigure()` is what joins the extension points: a class of the module is tagged by the
interface it implements, and nothing is registered by hand. A class declared with its own `set()`
line is **not** autoconfigured unless the line says so — add `->autoconfigure()` there, or the
service compiles fine and is never asked anything.

| Implement | And the module gets |
|---|---|
| `AuthenticatorInterface`, `AccessVoterInterface`, `PermissionProviderInterface` | a way to identify the visitor, a rule about what is allowed, permissions of its own |
| `ExternalIdentityProviderInterface`, `CaptchaProviderInterface` | a sign-in service, a way to tell a visitor from a bot |
| `ContentTransformerInterface`, `EmbedProviderInterface`, `HtmlPolicyProviderInterface` | a step of the content pipeline, a media site whose links become players, a policy its HTML is cleaned by |
| `MigrationSourceProviderInterface` | a directory of migrations besides its own |
| `MenuItemProviderInterface` | a line in the main menu, its part for the staff or the admin menu, with a badge counted when the menu is drawn; or a quick action at the top of the dashboard (`MenuArea::AdminActions`) |
| `SitemapUrlProviderInterface` | a group of addresses in the sitemap |
| `VisitorPlaceProviderInterface` | the name of a page of its own where the site says where a visitor is |
| `SystemNotificationProviderInterface` | something of its own waiting for a signed-in visitor: a line of the notifications page, a number in the badge of the header |
| `HomepageBlockProviderInterface` | a block of the home page: a template of its own and the data for it |
| `AvatarCatalogProviderInterface` | a link to its ready-made avatars beside the avatar in the form of the profile |
| `ProfileSectionProviderInterface` | a link and optional count and preview in another user’s profile |
| `PublicProfileProviderInterface` | what a member wrote in the module, in the card guests and search engines see: figures and lists of links; only what a guest may read |
| `MemberListProviderInterface` | the list of the members as the step above a profile in its breadcrumbs |
| `AccountRowProviderInterface` | a link and count for the signed-in account in its own cabinet |
| `DashboardAttentionProviderInterface` | a line in "Needs attention" on the dashboard of the panel: a queue of its staff or a problem, with a number and a link to where it is dealt with |
| `SystemCheckInterface` | a diagnostic check on `/admin/system_check`; see `system-checks.md` for metadata, profiles and tests |
| `DashboardMetricProviderInterface` | a card among the numbers of the dashboard: today's count, the change since the day before and a line of the last two weeks (count by day with `Johncms\Database\Query\DailyCounts`) |
| `CommentFeedSourceInterface` | its comments in the feed of the panel (`/admin/comments` and the dashboard), the newest first, for whoever moderates them |
| `Symfony\...\Console\Command` | a command of `system/bin/console`, tagged `console.command` — name and description go in `#[AsCommand]`, so it is listed without being built |
| `Twig\Extension\ExtensionInterface` | a function or filter its templates call |
| `RuleConstraintFactoryInterface` | a rule the validator can be asked for |
| `ResetInterface` | a service the kernel clears between requests |

A profile section provider gets the profile owner’s ID. Check the viewer’s access before
returning the section and fetching its data. Apply visibility to the count and preview using
the same access rules as the destination. Return null when the viewer cannot use the section.
The section becomes a block beside the activity feed: `count` turns its header link into
"all N", and `counterLabel` is the line shown instead of a preview when there is nothing to
preview.
An account row provider reads the current account from `CurrentUser` and takes no owner ID.

The two Twig environments a page does not use — mail and the installer — are not autoconfigured:
an extension meant for one of them is tagged by hand with `johncms.twig_extension.mail` or
`johncms.twig_extension.install`.

## Routes & Middleware

```php
return static function (RouteCollection $router): void {
    $mailGroup = $router->group('', function (RouteCollection $r): void {
        $r->get('/mail/contacts/', ContactController::class);
        // ... other routes
    });
    $mailGroup->addMiddleware(AuthorizedUserMiddleware::class);
};
```

A gate of the module lives in `src/Application/Middlewares/`. `MiddlewareInterface::handle()`
returns a `Response` — the pipeline normalises the answer of the action before the stack runs, so
nothing here is typed `mixed`:

```php
final readonly class SubscriberMiddleware implements MiddlewareInterface
{
    public function __construct(private CurrentUser $currentUser) {}

    public function handle(Request $request, callable $next): Response
    {
        if (! $this->currentUser->isValid()) {
            pageNotFound();
        }
        return $next($request);
    }
}
```

Plain "must be signed in" needs no middleware of the module: the core ships
`Johncms\Http\Middleware\RequireAuthMiddleware`, and a whole route is closed by a permission with
`->permission(...)`.

**Trailing slash convention:** define routes *without* a trailing slash (`/downloads/search`), but use a trailing slash in template and controller links (`/downloads/search/`). `RequestPathNormalizer` decodes the path and strips the trailing slash before matching, so both variants work at runtime.

## Localization

A new module gets its own gettext domain, named after its alias. Create the `locale/` directory: from then on `translate-scan` finds the module through its `module.php` and writes `locale/<alias>.pot` from `src/`, `templates/` and `config/` (other paths: `'translations' => ['sources' => [...]]` in `module.php`).

A module of the release also needs a `crowdin.yml` `files` entry, otherwise the domain never reaches Crowdin:

   ```yaml
   - source: /modules/johncms/<module>/locale/<module>.pot
     translation: /modules/johncms/<module>/locale/%two_letters_code%.po
     languages_mapping: *languages_mapping
   ```

Then generate the template and the runtime dictionaries:

```bash
docker compose exec -T php-fpm composer translate-scan
docker compose exec -T php-fpm composer translate
```

Add a `<lang>.po` in `modules/johncms/<module>/locale/` for each language you were asked to translate. For the full pipeline and Crowdin commands, read `.agents/localization.md`.

## IDE Template Navigation

A module the registry loads gets the Twig namespace of its alias without registering anything —
a module of the release is listed in `config/autoload/modules.global.php`, anything else is
recorded in the generated `modules.local.php`. The IDE cannot infer that convention, so regenerate the file it
reads after adding the module:

```bash
docker compose exec -T php-fpm php system/bin/console twig:ide-config
```

Commit the resulting `ide-twig.json`. The verification gate runs the command with `--check` and
fails while the file is stale.

## Template Notes

Templates live in `<module directory>/templates/{public,admin}/` and are reachable as
`@<alias>/public/<page>.twig` — the namespace is the alias and the directory is the one the
manifest was read from, so a module Composer left in `vendor/` is reachable the same way. A controller returns `ViewResponse` with the template name and
the data; the page extends `@theme/layouts/default.twig` (or `@admin/layouts/default.twig` in
the panel) and fills `{% block content %}`.

The full set of rules — namespaces, environments, components, the traps — is in
`.agents/templates.md`.

## Update declarations and hooks

`system:update` runs migrations, safe declaration synchronization, every loaded module's
`Installer::update()` hook (including bundled modules), final declaration validation and cache clearing.
Hooks must inspect database state, tolerate equal versions and be safe to retry after failure.
Implement `Johncms\Updates\DeclarationSynchronizerInterface` to register a declaration provider;
`owner()` returns the module key (or `system` for core). Implementations are automatically tagged.
`synchronize()` makes safe changes; leave resolvable differences for hooks. `validate()` throws an
actionable exception if differences remain after all hooks. Neither phase may silently swallow errors.

`Johncms\Updates\SystemUpdateStateInterface::isRequired()` reports an incomplete CMS/module update
or pending migrations, which is what the panel warns about. A module that cannot serve its data
until an update completes asks `isRequiredFor('vendor/module', ...)` instead, naming itself and what
it stands on, and refuses mutations and renders a maintenance response: the failed update of an
unrelated module must not take it down. Completion markers live outside
the cache. Only a successful full update acknowledges the CMS version; scoped module completion
does not acknowledge an unrelated failed full update. Lifecycle mutations and their fresh-process
completion acquire the same lock in separate phases, with a pending marker between them.
Module update completion requires CLI PHP at `PHP_BINDIR . '/php'` and `proc_open`.

Historical collection imports use `CollectionsImportApiInterface` inside `Installer::update()`.
`SystemUpdater` opens the shared `SystemOperationContext` only around the hook and closes it in
`finally`; declarations and ordinary user operations have no import scope. No request parameter
can enable it. Use the collections API for reads and mutations; it returns immutable DTOs,
with explicit `item.*` / `field.*` query references. See `docs/modules/collections.md`.

## Collection content lifecycle

A module consuming collections registers its `CollectionChangeHandlerInterface` implementation
with the `johncms.collections.change_handler` tag. `withinTransaction()` performs required related-row
changes using the shared `ConnectionInterface`/PDO and may abort the mutation. `afterCommit()`
updates derived data or deletes physical files only after the outer transaction commits. Historical
imports skip that phase; rebuild once at the end of the update hook. Handle `item`/`section` actions
`saved`, `moved`, `deleted`; collection/schema changes use entities `collection` and `field`.

Use `ConnectionInterface::transaction()` or the ORM transaction API for an outer transaction.
Direct raw-PDO transaction boundaries cannot deliver after-commit callbacks and are rejected for
collection mutations. `AfterCommitException` means the original data is already committed: fix and
rebuild derived data instead of repeating the mutation. Independent post-commit callbacks still run
when one fails. Do not catch and hide required-handler or derived-handler errors.


## Declared collections

Modules can implement `CollectionDeclarationProviderInterface` and register the provider
with `johncms.collections.declaration_provider`. Use the installed module key in `owner()`
and stable declaration keys. Labels use `CollectionLabelDTO::translatableLabel()` with
literal domain/message arguments. Declare a dependency on collections. Schema synchronizes
before update hooks; incompatible changes require explicit trusted schema/data conversion
and are validated after hooks. Never adopt custom fields on code collisions. Register
`CollectionOwnerUrlProviderInterface` with `johncms.collections.owner_urls` for owner URLs;
owned collections have no duplicate catch-all pages. See `docs/modules/collections.md`.
