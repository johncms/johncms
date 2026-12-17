---
source: 8e8ca3f12f
description: How to package a module for distribution
---

# Publishing a module

A module distributed to other sites is a regular Composer package with one important difference: its type is `johncms-module`.

## Package composer.json

```json
{
    "name": "vasya/blog",
    "description": "Blog for JohnCMS",
    "type": "johncms-module",
    "license": "MIT",
    "require": {
        "php": "^8.4"
    },
    "autoload": {
        "psr-4": {
            "Vasya\\Blog\\": "src/"
        }
    }
}
```

`composer require vasya/blog` puts the package in `vendor/vasya/blog`, where the CMS can find it: it asks Composer which packages of type `johncms-module` are installed. No file moving plugin is needed, and nothing is moved.

After installing the package, Composer prints the next steps. Installing the module remains a separate step because that is when its migrations run.

## Manifest

The package must include `module.php` next to `composer.json`:

```php
<?php

declare(strict_types=1);

return [
    'key'      => 'vasya/blog',
    'alias'    => 'blog',
    'name'     => 'Blog',
    'version'  => '1.0.0',
    'requires' => [
        'php'     => '^8.4',
        'johncms' => '^10.0',
    ],
    'autoload' => ['psr-4' => ['Vasya\\Blog\\' => 'src/']],
];
```

* `key` must match the package name and the path to the module directory;
* `alias` is a short name used for the template namespace (`@blog`), translation domain and migration source. **Do not change it after release**: the migration log is stored under this name;
* `version` is compared during updates and used in asset URLs;
* `requires.modules` lists the modules your module needs. The system will refuse to disable them while your module is installed.

The namespace is declared twice, in `composer.json` and the manifest. The first is for Composer's package in `vendor/`; the second is for the system if the module is unpacked from an archive into `modules/`.

## Zip archive

For sites without SSH access, create an archive with one directory containing `module.php` and all other files.

```
blog-1.0.0.zip
└── blog-1.0.0/
    ├── module.php
    ├── composer.json
    ├── config/
    ├── src/
    ├── templates/
    ├── migrations/
    └── public/
```

The directory name inside the archive does not matter; the manifest's `key` determines where the module goes. If the module uses its own libraries, include a `vendor/` directory in the archive and list it in the manifest:

```php
'autoload' => [
    'psr-4' => ['Vasya\\Blog\\' => 'src/'],
    'files' => ['vendor/autoload.php'],
],
```

Avoid adding dependencies where possible. A library that is already in the core but at a different version can cause hard-to-find errors.

## Styles and scripts

The module ships **already built** files: a regular site has neither Node.js nor a bundler.

```php
'assets' => [
    'source'  => 'public',
    'entries' => ['public' => ['js/blog.js', 'css/blog.css']],
],
```

During installation, these are copied to `public/modules/<alias>/`; when the module is disabled, they are removed. Only files loaded by the browser go into the document root; `.php` files are not included among the assets.

Include a separate file in a template with `{{ module_asset('blog', 'images/logo.png') }}`. The theme layout includes everything listed in `entries` automatically.

## Menu item

To make the module visible, declare a menu item by implementing `Johncms\View\Menu\MenuItemProviderInterface`:

```php
public function __construct(private PostRepositoryInterface $posts)
{
}

public function menuItems(): iterable
{
    return [
        new MenuItem(
            MenuArea::Main,
            d__('blog', 'Blog'),
            '/blog/',
            icon: 'book',
            weight: 50,
            counter: fn (): int => $this->posts->countPublishedSince(time() - 86400),
        ),
        new MenuItem(MenuArea::Admin, d__('blog', 'Blog'), '/admin/blog', permission: 'blog.manage'),
    ];
}
```

A menu item the visitor is not allowed to access will not reach the template. The theme displays these items automatically; you do not need to edit it.

`counter` shows what is new in the section as a number next to the item. It is calculated only when the menu is rendered, so keep the calculation light or cache expensive work. Return 0 when there is nothing new, and no counter is shown.

Where the item appears:

| Area | Location |
|---|---|
| `MenuArea::Main` | Main site menu sections and home page tiles, one for each section |
| `MenuArea::Staff` | Staff section of the main menu, below the separator and in red; set its permission in `permission` |
| `MenuArea::Admin` | Admin panel menu |
| `MenuArea::AdminActions` | Quick action buttons on the admin panel home page; see [Admin dashboard](admin-dashboard.md) |

## Installing and removing data

The `src/Install/Installer.php` class (which extends `Johncms\Modules\Installer`) has four methods. Each must be safe to run more than once:

| Method | When it is called |
|---|---|
| `install()` | After migrations during installation; for settings, reference data and directories |
| `update($from, $to)` | After migrations during an update |
| `uninstall()` | During removal, while the module is still loaded; for uploaded files and records in shared tables |
| `installDemoData()` | If demo data was requested during installation |

Tables are not created here; the module's migrations (`migrations/`) handle them. If even one migration cannot be rolled back, removal with data cleanup is rejected, and the module cannot clean up after itself.
