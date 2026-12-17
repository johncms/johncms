---
source: 56420456af
---

# Module structure

Modules are in the **modules** folder, each inside its vendor's folder: `modules/<vendor>/<module>`. Modules shipped with the CMS are in `modules/johncms/`; a third-party developer's module is in a folder named after them, for example `modules/mysite/partners`.

This layout lets two developers publish modules with the same name without conflicts.

The required structure is small: the module root must contain the **module.php** manifest — without it, the folder is not considered a module — while the system looks for configuration, templates, translations and migrations by convention in `config`, `templates`, `locale` and `migrations`. The module defines where its classes are in the manifest.

Since version **9.9**, a layered structure is recommended for code: source files in **src**, divided into layers (Application, Domain, Infrastructure). This structure makes large modules easier to maintain and refactor.

A module usually has this structure:

* modules
  * vendor\_name
    * module\_name
      * module.php
      * config
      * locale
      * migrations
      * public
      * src
        * Application
        * Domain
        * Infrastructure
        * Install
      * templates

Let's look at the structure in more detail and see what each part is for.

* **modules** — the system folder for modules.
  * **vendor\_name** — the vendor folder (for example, johncms for shipped modules).
    * **module\_name** — the folder named after the module (for example, forum, community, etc.).
      * **module.php** — the module manifest: key (`vendor/module`), short name (`alias`), name and class namespace. Without it, the folder is not considered a module.
      * **config** — module configuration: routes (`routes.php`) and service registration in the container (`services.php`).
      * **locale** — module localization files. This folder is usually present for multilingual modules.
      * **migrations** — the module's migrations; its tables are defined here and nowhere else (see [Database migrations](../database/migrations.md)).
      * **public** — built module styles, scripts and images. They are copied to the document root on installation, to `public/modules/<alias>/` (see [Publishing a module](publishing.md)).
      * **src** — module source code, divided into layers.
        * **Application** — application layer: controllers (`Controllers`), use cases (`UseCases`), data transfer objects (`DTO`), services (`Services`), middleware (`Middlewares`), console commands (`Console`), exceptions (`Exceptions`).
        * **Domain** — domain layer: models (`Models`), repository contracts (`Repository`), entities (`Entities`), enums (`Enums`).
        * **Infrastructure** — infrastructure layer: repository implementations and data storage (`Persistence/Repository`).
        * **Install** — `Installer.php` with the module's demo data. It does not create tables; migrations do that.
      * **templates** — module templates: public pages in `public`, admin panel pages in `admin`.

::: info
Nested folders in `src` (for example, `Controllers`, `UseCases`, `Repository`) are created as needed, when the first class is added. There is no need to create every folder in advance.
:::

A module distributed through composer also has its own `composer.json` next to the manifest; see [Publishing a module](publishing.md).

## Class autoloading

Module classes are loaded according to PSR-4. The manifest declares the namespace and the folder it maps to:

::: code-group
```php [modules/vendor_name/module_name/module.php]
'autoload' => ['psr-4' => ['Vendor\\ModuleName\\' => 'src/']],
```
:::

The path is relative to the module folder, so it works the same for modules in `modules/` and modules installed by composer in `vendor/`. Classes are registered when the module loads, so there is no need to run `composer dump-autoload`; a disabled module is also hidden from the autoloader.

::: info
Shipped modules have no `autoload` field in their manifests: their namespaces (`Johncms\Modules\…`) are declared in the root `composer.json`, where composer builds an optimized class map. Third-party modules must not add entries there: this file belongs to the CMS distribution and is overwritten during updates.
:::

Formally, `autoload` can point to any folder inside the module, including its root. This is how modules written before 9.8 are autoloaded when their `Controllers` and `Install` folders are in the root. For new modules, use `src/` and the layered structure described above.
