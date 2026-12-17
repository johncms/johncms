---
source: ea5f4b76e7
---

# Creating a theme

Let's create a simple first theme. We will start with a task that almost every JohnCMS site owner faces: changing the home page and logo. Before creating a theme, let's outline the work.

### **What we will do**

* Create a theme named `lesson`.
* Change the home page. Instead of the default text, display “Welcome!” in large letters.
* Replace the site logo. Use our own PNG image instead of the JohnCMS logo.
* Change the navigation sidebar color from white to a dark shade that suits the design, and change the icon color to match.

::: danger
#### Warning

The engine has a system theme named **default**, included in the distribution and located in `/themes/default`. It contains all files required by default: templates, styles, images, scripts, and more. Each module may also have its own template directory at `modules/<vendor>/<module>/templates`, and its compiled styles and scripts are placed in `public/modules/<alias>` when installed.

**Do not edit or delete files in these directories, and do not add files to them.** Doing so can break compatibility with future updates or cause errors that make the engine unusable.
:::

#### Step-by-step instructions

1. Create a `lesson` directory in `/themes`.
2. Open the admin panel and go to system settings. Select **lesson** from the list of available themes and save. The site now uses the `lesson` theme, and your changes will appear immediately.
3. To change the home page, edit its template in the `/modules/johncms/homepage` module. Public module templates are in `/templates/public`, and admin templates are in `/templates/admin`. The home page template is `/modules/johncms/homepage/templates/public/index.twig`. As the warning above says, do not edit the module template itself. Copy it to your theme first, then edit the copy. Do not move it; the original file must remain in place.
4. Copy it to `/themes/lesson`, the theme directory created above. Theme templates are in the `templates` subdirectory, which mirrors the module structure. To avoid conflicts (many modules may have an `index.twig`), create a subdirectory under `templates` named after the module alias — the name after `@` in the template name — and copy the required file there.
5. Create `/themes/lesson/templates/homepage/public/` and copy `index.twig` there. While the `lesson` theme is active in the admin panel, the home page uses this copy. Changes appear immediately. If the copy does not work, delete it and the site will use the template from the **default** theme again.

#### Page template structure

Templates use [Twig](https://twig.symfony.com/). A page declares which layout it extends and fills in its blocks:

```twig
{% extends '@theme/layouts/default.twig' %}

{% block content %}
    <h2>Welcome!</h2>
{% endblock %}
```

Namespaces: `@theme` for theme templates, `@admin` for admin panel markup, and `@module_name` for module templates. The theme layout provides the `content`, `breadcrumbs`, `sidebar_user`, `sidebar_menu`, `footer_content`, `styles`, and `scripts` blocks.

Everything a template prints is escaped automatically, so output data directly as `{{ variable }}`.

::: info
A working example of a theme consisting of one file is in `/themes/example`. Its page explains the same process, and you can open it in a browser by enabling the theme in settings.
:::
