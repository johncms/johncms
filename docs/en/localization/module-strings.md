---
source: 871a3a8247
description: How a module translates its strings — translation functions, domains, contexts and dictionary files
---

# Localizing a module

Every string a visitor sees is written in the code in English and wrapped in a translation function. The scanner collects those strings into the module's translation template, translators translate them into their languages, and on the site the function puts in the translation in the visitor's language. When there is no translation, the English text itself is shown.

```php
$title = __('Partners');
```

```twig
<h1>{{ __('Partners') }}</h1>
```

## Translation functions

The functions work the same way in PHP and in Twig templates, and the scanner finds them in both.

| Function | What it does |
|---|---|
| `__('Text')` | translation in the domain of the current module |
| `d__('domain', 'Text')` | translation in the given domain |
| `n__('%d post', '%d posts', $count)` | plural forms |
| `dn__('domain', '%d post', '%d posts', $count)` | plural forms in the given domain |
| `p__('context', 'Text')` | translation with a context |
| `dp__('domain', 'context', 'Text')` | with a context in the given domain |
| `np__('context', '%d post', '%d posts', $count)` | plural forms with a context |
| `dnp__('domain', 'context', '%d post', '%d posts', $count)` | all of it together |

The string the scanner looks for must be written in the call as it is, as a literal. If the text or the context is built at runtime (`__($label)`, `__('Status: ' . $name)`), the scanner does not see it, and such a string can never be translated.

## How to write strings

* **In English.** The English text is both the key of the translation and what the visitor sees when there is no translation into their language.
* **As a whole phrase.** Do not build a sentence from pieces: in another language the words go in a different order, and the pieces take different cases.
* **With placeholders instead of concatenation.** The variable part goes in through `%s` and `%d`, and the translator decides where it stands:

  ```php
  sprintf(__('Posted by %s'), $author);
  ```

  ```twig
  {{ __('Posted by %s')|format(author) }}
  ```

  With several placeholders, number them — `%1$s`, `%2$s`: the translator may need to swap them.

* **Markup inside the string.** If a phrase needs a link or a line break, the tag is written right in the text, and the template prints such a string with `|raw`. An ordinary string without markup is escaped automatically and does not need `|raw`.

## Plural forms

`n__()` takes the English form for one item, the form for many, and the number. Which form to show is decided by the rule of the target language: English has two forms, Russian and Ukrainian have four, some languages have one.

The function does not put the number into the text — `sprintf` or the `format` filter does:

```php
sprintf(n__('%d post', '%d posts', $count), $count);
```

```twig
{{ n__('%d post', '%d posts', count)|format(count) }}
```

## Contexts

A short string is one key for every place it occurs. "Close" on a dialog and "Close" on a forum topic get the same translation, though in many languages these are different words. Do not work around it with a longer, "neutral" English phrase — give the string a context:

```twig
<button>{{ p__('topic', 'Close') }}</button>
<button>{{ p__('dialog', 'Close') }}</button>
```

These are two different strings, and the translator translates each in its own way. The translator sees the context too, so name the thing the text is about: in English, in lower case — `topic`, `device`, `session`.

A context is needed when the same short label (a button, a column heading, a status) means different things in different places. A phrase that is clear on its own does not need one.

::: warning
A string with a context and the same string without one are different strings. If you replace `__('End')` with `p__('session', 'End')`, the existing translations do not carry over to the new string: they have to be moved in the `.po` files by hand.
:::

## Domains

Translations are split into domains: each module has its own domain, named like its alias in `module.php`, and the core has the `system` domain.

`__()` translates in the domain of the current module, and there is no need to load it: the module's routes are marked with it, and on its pages the controllers and templates take strings from its dictionary.

But a module's code also runs on other pages: a block on the homepage, a menu item, a place in the "Who is online" list, a notification. There the current module is the one the page belongs to, and `__()` would look for the translation in its dictionary. In such code, name the domain explicitly:

```php
d__('partners', 'Our partners');
```

The same `d__()` takes a ready string from another domain, for example from the system one: `d__('system', 'Close')`. The dictionary of another module is loaded by itself.

## Translation files

Everything about translations is in the module's `locale` folder:

```
modules/mysite/partners/
└── locale/
    ├── partners.pot      # template: every string of the module, without translations
    ├── ru.po             # Russian translations
    ├── ru.lng.php        # dictionary the site reads
    └── ...
```

* **`.pot`** is created by the scanner from the module's code. It is not edited by hand.
* **`.po`** holds the translations into one language. It is the only file edited by hand or in a program such as Poedit. To start a translation into a new language, copy the `.pot` to `<language code>.po` (`ru.po`, `de.po`) and set `Language` and `Plural-Forms` in its header — the easiest way is to copy them from the `.po` of any CMS module in that language.
* **`.lng.php`** is built from the `.po`. The site reads only this file, so a module ships with its `.lng.php` — without it there is no translation on the site.

Working with translations takes two commands:

```bash
# Update the .pot from the module's code
composer translate-scan -- --module=partners

# Build .lng.php from every .po
composer translate
```

Without `--module` the scanner updates the templates of every module and of the core. A module can be named by its alias (`partners`) or its key (`mysite/partners`). Only the template of the named module is written, but everything is read: a `d__('partners', …)` string in the code of another module also gets into `partners.pot`.

::: tip
After `translate-scan` new strings appear in the `.pot`, but not in the `.po`. Translation programs can update a `.po` from its template: Poedit has the "Update from POT file" command for that.
:::

## What is scanned

The scanner finds a module by itself — through its `module.php` — if the module has a `locale` folder. There is no need to register the module anywhere else.

By default strings are looked for in the module's `src`, `templates` and `config` folders, in `.php` and `.twig` files. The rest — tests, examples, dependencies in `vendor`, migrations — is not scanned: strings from there do not get into the template.

If the module's code is laid out differently, list the paths in `module.php`:

```php
return [
    'key'          => 'mysite/partners',
    'alias'        => 'partners',
    'translations' => [
        // Paths relative to the module, scanned instead of src, templates and config
        'sources' => ['src', 'views', 'lib/Widgets.php'],
    ],
];
```

The list replaces the default paths rather than adding to them: exactly what is listed is scanned. Folders and single files are allowed, but only inside the module — the system does not accept a path like `../other` and reports an error in `module.php`.

A module installed through Composer lives in `vendor` and ships with its own ready translations, so the scanner skips it. Its template can be updated only by naming the module explicitly in `--module`.
