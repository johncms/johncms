---
source: 1cbed19e1c
---

# Default theme structure

Theme templates are in the **themes** directory. Their compiled styles, scripts, and images are in **public/themes**.

A JohnCMS theme usually has this structure:

* themes
  * theme_name
    * src
    * templates
    * theme.php
* public
  * themes
    * theme_name
      * assets

No directories are required. A theme can consist of one file, such as an override for the home page template. Anything missing from it is taken from the parent theme, then from **default**, and then from the module itself.

The **theme.php** file is the theme manifest. It specifies the name, parent theme (`parent`), build entries (`entries`), and settings. A theme without a manifest is treated as a child of **default**.

The structure inside **templates** mirrors what the theme overrides:

* `templates/layouts/` — site page layouts (`@theme/layouts/…`)
* `templates/components/` — shared components: alerts, pagination, editor, and so on
* `templates/pages/` — system pages: action result, 403 and 404 errors
* `templates/admin/` — admin panel markup (`@admin/…`)
* `templates/emails/` — email templates
* `templates/module_name/` — overrides for a specific module

::: info
The **assets** directory is separate from the rest of the theme because the site document root is **public**; only its contents are served to the browser. Source files (**src**) and page templates (**templates**) are not accessible from the web.
:::

#### What is a theme in JohnCMS?

Structurally, a theme is any directory inside **/themes**. The default theme is **default**. It contains all files required by default: templates, styles, images, scripts, and more. Each module may also have its own templates directory at **modules/&lt;vendor&gt;/&lt;module&gt;/templates**, and its compiled styles and scripts are placed in **public/modules/&lt;alias&gt;** when installed.

::: info
To customize the default theme partially, create a theme containing only the files you want to change. Preserve the same file paths inside your custom theme. See the relevant page for more about [creating a theme](creating-a-theme.md).
:::
