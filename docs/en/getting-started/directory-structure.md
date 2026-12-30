---
source: 614b6facc5
---

# Directory structure

JohnCMS has the following folders:

* config
* data
* modules
* public
* system
* themes

::: info
The root of the site (document root) is the **public** folder. Everything else lies next to it and is not reachable over HTTP.
:::

### public

The only folder a browser can reach. It holds the entry point `index.php`, `favicon.ico`, `robots.txt`, the generated sitemaps `sitemap*.xml`, and:

* **assets** — the place for the **emoticons** folder with the smilies of a site of a former version: an update moves them to the catalogue of smilies;
* **install** — the web installer (see below);
* **modules** — the built styles, scripts and images of the installed modules (`public/modules/<alias>`); the folder appears when a module that brings them is installed and is emptied when the module is switched off;
* **themes** — the built styles, scripts and images of the themes (`public/themes/<theme>/assets`);
* **upload** — the files of the modules: downloads, forum attachments, the library, albums, avatars, smilies and the files of private messages.

### config

The configuration files the system needs.\
**routes.php** sets up the addresses of the pages.\
**constants.php** holds the constants the system needs.\
The **autoload** subfolder holds the files the system loads by itself. Configuration files are described in detail here: [Configuration files](../basics/configuration.md).

### data

System data such as the cache and the logs.

### modules

The modules of the system, each inside the folder of its vendor (`modules/<vendor>/<module>`); everything shipped with the CMS is in `modules/johncms`.\
The structure of a module folder is described in [Module structure](../modules/structure.md).

### system

All the system libraries.\
Better not change or add anything here, so that upgrading to the next versions of JohnCMS stays simple.

### themes

The sources of the site themes: `src` (source styles and scripts) and `templates` (page templates). The built styles, scripts and images lie apart, in `public/themes/<theme>/assets`, because the web server hands them to the browser.

This folder holds the **default** theme. **Better not change anything** in its folder, so that upgrading to the next versions of JohnCMS stays simple.\
To customize the theme, create a folder of your own and copy the contents of default into it.\
More on themes in the corresponding section of the documentation.
