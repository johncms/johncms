---
source: d415022018
---

# Customizing theme styles

## Requirements

Download and install Node.js on your computer, then restart it. Install JohnCMS on your computer if you have not already done so.

## Where styles and scripts are stored

Theme style and script sources are in **themes/theme_name/src**:

* **src/scss** — site styles; the main `app.scss` file includes the others.
* **src/js** — site scripts; the main file is `app.ts`.
* **src/admin** — the same for the admin panel.

Compiled files go to **public/build** because **public** is the site document root. The browser should receive only compiled files, not their sources.

A template does not specify the compiled file path; it names the build entry:

```twig
{{ vite('public') }}
```

The system gets the actual file from the theme manifest. The `theme.php` file has an `entries` section:

```php
'entries' => [
    'public' => 'themes/default/src/js/app.ts',
    'admin'  => 'themes/default/src/admin/js/app.ts',
],
```

This lets the **default** theme layout inherited by your theme load your build. A theme with no source files does not specify `entries` and uses the parent theme's build.

## A theme with its own styles

1. Create **themes/my_theme** and copy the **src** directory from the **default** theme.
2. Create a **theme.php** file in it:

```php
<?php

declare(strict_types=1);

return [
    'name'    => 'My theme',
    'parent'  => 'default',
    'entries' => [
        'public' => 'themes/my_theme/src/js/app.ts',
    ],
    'settings' => [],
];
```

There is no need to change the build configuration: **vite.config.js** reads `entries` from all theme manifests, so the new theme is included as soon as it has a `theme.php`. If an entry file does not exist, the build stops and reports its path.

3. Install dependencies and run the build. Open a terminal, go to the JohnCMS installation directory, and run:

```bash
npm install
npm run build
```

`npm run build` compiles and minifies the files; these are the files to upload to the site. While working on a theme, `npm run dev` is more convenient: the builder watches for changes and updates the page automatically.

4. Open the admin panel, go to system settings, and select your theme from the list.

## Changing the sidebar color

Open **themes/my_theme/src/scss/app.scss**, the main style file that includes the others. Find these lines:

```scss
// Left sidebar
@import "sidebar";
```

This line includes **sidebar.scss** from the same directory. It contains familiar CSS with nested selectors and other SCSS features.

The menu color is set near the top of the file:

```scss
background-color: #ffffff;
```

Change the color code and save the file. If `npm run dev` is running, the change appears on the site immediately; otherwise, run `npm run build`.
