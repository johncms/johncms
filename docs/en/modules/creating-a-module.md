---
source: 86432e1b92
---

# Creating a module

Let's create our first simple module.\\
It will be a simple page with a list of our partners.

As we already know, modules are located in the **modules** folder, each inside its vendor's folder.

A vendor is your name or your studio's name; it also becomes the first part of the package name if you decide to publish it. Let's use **mysite** as an example: the path to the module folder will be **modules/mysite/partners**.

For now, we will create a simple module without multilingual support.

The module source code is located in the **src** folder and is divided into layers (Application, Domain, Infrastructure). See [module structure](structure.md) for details. Our simple page needs only the application layer (Application), configuration and templates.

After completing all the steps in this article, we will have this structure:

* modules
  * mysite
    * partners
      * module.php
      * config
        * routes.php
        * services.php
      * src
        * Application
          * Controllers
            * PartnersController.php
      * templates
        * public
          * index.twig

Controllers avoid writing a large amount of boilerplate needed to get started and make route configuration easier: you do not have to write the logic that determines which page to show the user.

Controllers are ordinary PHP classes. JohnCMS uses [PSR-4](https://www.php-fig.org/psr/psr-4/) autoloading for module classes. For it to work, follow a few rules:

1. Module classes must be in the **src** folder inside the module, and the [namespace](https://www.php.net/manual/en/language.namespaces.rationale.php) must match the folder structure. You can use any directories inside **src** to group classes logically.
2. The namespace is declared in the module manifest, the **module.php** file. You do not need to modify the root `composer.json`: it belongs to the CMS distribution and will be overwritten when the CMS is updated.

## Module manifest

A folder becomes a module when it contains a **module.php** file, the manifest. Create it in the module folder's root:

::: code-group
```php [modules/mysite/partners/module.php]
<?php

declare(strict_types=1);

return [
    // Key: vendor and module name. Must match the folder path.
    'key'      => 'mysite/partners',

    // Short name: template namespace (@partners), translation domain and
    // migration source. It cannot be changed after the module is released.
    'alias'    => 'partners',

    // Module name for the admin panel.
    'name'     => 'Partners',

    // Module version. Compared during updates and used in asset URLs.
    'version'  => '1.0.0',

    // Module class namespace and the folder inside the module that it maps to.
    'autoload' => ['psr-4' => ['Mysite\\Partners\\' => 'src/']],
];
```
:::

The namespace of our module will be **Mysite\Partners**, and it points to the **modules/mysite/partners/src** folder. Classes are registered when the module is loaded, so you do not need to run `composer dump-autoload` — a disabled module is also hidden from the autoloader.

::: info
The `Johncms\Modules\…` namespace is reserved for bundled modules. Use your own namespace to avoid class name collisions.
:::

If `alias` is not specified, it is built from the key: `mysite.partners`. A short name is more convenient, but it must be unique: two modules cannot use the same one. Two names that do not belong to any module are also reserved: `system` is the namespace for the CMS's own migrations and translations, and `theme` is the namespace for a theme's templates. The system marks a module with either alias as broken and refuses to install it. The alias does not have to match the folder name — a module `mysite/partner-list` with the alias `partners` will respond to `@partners`, `d__('partners', …)` and `migrate --source=partners` in the same way.

The other manifest fields (`requires`, `assets`, `system`) are described in [Publishing a module](publishing.md).

## Creating a controller

Let's create our first controller to display the partners page.

According to the standard [module structure](structure.md), controller classes are located in **src/Application/Controllers**. Given the declared namespace, the full namespace of our controller will be `Mysite\Partners\Application\Controllers`.

Let's create the **PartnersController.php** file with this content:

::: code-group
```php [modules/mysite/partners/src/Application/Controllers/PartnersController.php]
<?php

declare(strict_types=1);

namespace Mysite\Partners\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;

final readonly class PartnersController
{
    public function __construct(
        private NavChain $navChain,
    ) {
    }

    public function __invoke(): ViewResponse
    {
    }
}
```
:::

Let's go through this code:

* The controller is declared as `final readonly class` — this is the recommended style for new classes.
* Dependencies are passed through the constructor (constructor injection) and resolved automatically by the dependency injection container. We need:
  * `NavChain` — a service for working with the navigation chain (breadcrumbs).
* The `__invoke()` method makes the controller callable: it is executed when the route is requested. It returns a `ViewResponse` — the template name and its data. The controller does not render the page itself; the core does that.
* There is no need to load the module's localization: routes declared in `modules/mysite/partners/config/routes.php` are marked as belonging to this module, and the core loads its translation domain for every request. As soon as the module has a **locale** folder, `__()` in the controller and its templates will read strings from it. How to write strings and update translations is covered in [Localizing a module](../localization/module-strings.md).

Now let's complete the `__invoke()` method.

Add our page to the navigation chain:

```php
$this->navChain->add('Partners', '/partners/');
```

Prepare data for the template. Fill an array with our partners and pass it to the template:

```php
// Build the data array that will be passed to the template
$data = [
    'partners' => [
        [
            'name' => 'JohnCMS', // Partner name
            'url'  => 'https://johncms.com', // Link to the partner's website
        ],
        [
            'name' => 'Partner 2',
            'url'  => 'https://example.com',
        ],
        [
            'name' => 'Partner 3',
            'url'  => 'https://example.org',
        ],
    ],
];

return new ViewResponse(
    '@partners/public/index.twig',
    [
        // Title in the title tag and page heading (h1)
        'title'      => 'Partners',
        'page_title' => 'Our partners',
        'partners'   => $data['partners'],
    ]
);
```

Note the last lines. Each module has its own template namespace — its `alias`; it becomes available as soon as the module is installed. In `'@partners/public/index.twig'`, the part after `@` is the module alias, followed by the path to the file inside the **templates** folder.

The second argument is an array of data: its keys become template variable names. In our example, `title`, `page_title` and `partners` will be available in the template.

### Full controller file

::: code-group
```php [modules/mysite/partners/src/Application/Controllers/PartnersController.php]
<?php

declare(strict_types=1);

namespace Mysite\Partners\Application\Controllers;

use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;

final readonly class PartnersController
{
    public function __construct(
        private NavChain $navChain,
    ) {
    }

    public function __invoke(): ViewResponse
    {
        // Add the page to the navigation chain
        $this->navChain->add('Partners', '/partners/');

        // Build the data array that will be passed to the template
        $data = [
            'partners' => [
                [
                    'name' => 'JohnCMS', // Partner name
                    'url'  => 'https://johncms.com', // Link to the partner's website
                ],
                [
                    'name' => 'Partner 2',
                    'url'  => 'https://example.com',
                ],
                [
                    'name' => 'Partner 3',
                    'url'  => 'https://example.org',
                ],
            ],
        ];

        // The controller does not render the page itself; it returns the template name and its data.
        // The title tag and page heading (h1) are passed along with them.
        return new ViewResponse(
            '@partners/public/index.twig',
            [
                'title'      => 'Partners',
                'page_title' => 'Our partners',
                'partners'   => $data['partners'],
            ]
        );
    }
}
```
:::

## Registering services

The controller is created not by the router but by the dependency injection container — the same one that passes `NavChain` to the constructor. This means you must declare the module classes in the container; otherwise, requesting the page will end with an unknown service error.

The declaration is in the **config/services.php** file inside the module and is loaded automatically:

::: code-group
```php [modules/mysite/partners/config/services.php]
<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // All application layer classes: controllers, use cases, services.
    $services->load('Mysite\\Partners\\Application\\', dirname(__DIR__) . '/src/Application')
        ->autowire()
        ->autoconfigure()
        ->public();
};
```
:::

* `autowire()` — constructor dependencies are passed according to argument types;
* `autoconfigure()` — classes that implement extension points (access rights, menu items, captcha providers, etc.) are picked up without separate registration;
* `public()` — controllers can be fetched from the container by class name; this is what the core does when handling a route.

The path to the folder is given relative to the file (`dirname(__DIR__)`), not through the `MODULES_PATH` constant. This way, the module will also work if it is installed with Composer — such a package remains in the `vendor/` folder.

## Creating a template

Templates are written in Twig. Public module pages are in the **templates/public** folder, and admin pages are in **templates/admin**. Our page will be called **index.twig**.

The template name in the controller consists of the module alias and the path to the file: `@partners/public/index.twig`. There is no need to register the namespace; it appears automatically as soon as the module is installed.

::: code-group
```twig [modules/mysite/partners/templates/public/index.twig]
{#
    List of partners.

    @var partners array
#}
{% extends '@theme/layouts/default.twig' %}

{% block content %}
    <div>
        We work with the following partners:
    </div>

    <ul>
        {# Iterate over the partners and print each name as a link to the website #}
        {% for partner in partners %}
            <li><a href="{{ partner.url }}">{{ partner.name }}</a></li>
        {% endfor %}
    </ul>
{% endblock %}
```
:::

::: info
Twig escapes everything it prints, so there is no need to call `htmlspecialchars()` separately — and, conversely, do not escape data when saving it to the database.
:::

## Adding a route

Our module is almost ready, but it is not available in the browser yet. Let's fix that.\\
To give the module page URLs, create a `config/routes.php` file inside the module folder. The system will load it automatically.

::: code-group
```php [modules/mysite/partners/config/routes.php]
<?php

declare(strict_types=1);

use Johncms\Router\RouteCollection;
use Mysite\Partners\Application\Controllers\PartnersController;

return static function (RouteCollection $router): void {
    /*
     * /partners - This is the URL where our module page will be available.
     *
     * The second argument is the controller class. Since the controller
     * is callable (it implements the __invoke method), there is no need to specify a method name.
     */
    $router->get('/partners', PartnersController::class)->name('partners.index');
};
```
:::

The route is declared without a trailing slash, while links include one (`/partners/`): this is the general [convention](routing.md), and both variants work.

## Installing the module

The files are in place, but the system only considers our module **discovered** so far: installation is a separate step, and it runs the module's migrations and installer. Run:

```bash
php system/bin/console module:install mysite/partners
```

You can check that the system sees and has enabled the module with this command:

```bash
php system/bin/console module:list
```

You can also do this in the admin panel, under **Modules** (`/admin/modules`). The [Installing and removing modules](installation.md) article describes what happens when you install, disable and remove a module.

Our module is now available at **your-site/partners/**

## Listing in the online users list

Now let's tell the online module that we have a partners module and that it should show users viewing this page in the online users list.\\
Go to the **config** folder and create a **places.local.php** file there if it does not exist yet.

::: code-group
```php [/config/places.local.php]
<?php

declare(strict_types=1);

return [
    '/partners' => '<a href="/partners/">Viewing partners</a>',
];
```
:::

The key is the page path without a trailing slash, which is how the system sees it. The file extends `places.global.php`, which contains entries for bundled modules.

Great, our module is now fully functional. All that remains is to add a link to it in the main template or on any other page you choose.
