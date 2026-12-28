# Localization (i18n)

## Pipeline

Source strings are **English msgids in code** (gettext-style):

```
PHP/twig sources → composer translate-scan → <domain>.pot → <lang>.po → composer translate → <lang>.lng.php
```

Crowdin is synced **manually, via CLI commands only**. There is no automatic sync: nothing is pushed or pulled in the background, and no CI job updates the repo. The repository is the source of truth — a `.po` edited and committed here stays as-is until someone explicitly runs a Crowdin command.

* `composer translate-scan` (`i18n:scan`) — regenerates `<domain>.pot` templates. Module domains come from the modules themselves (see Domains); `system` and `install` are described in `ScanDomainResolver`. `--module=<alias|key>` or `--domain=<name>` writes just that template (every domain is still scanned, so cross-domain `d__()` strings are not lost).
* `composer translate` (`i18n:translate`) — converts every `.po` file (`system/locale/*.po`, `modules/*/*/locale/*.po`, `public/install/locale/*.po`) into `.lng.php` dictionaries used at runtime.

* `i18n:status` — how much of each template is translated, by language and module: `--module=<alias>`, `--locale=<code>`, `--missing` to list the strings, `--strict` to fail on an incomplete translation. `/admin/languages` shows the same numbers (`Johncms\System\i18n\Coverage\TranslationCoverage`). Both compare `.po` with `.pot`, so run `translate-scan` first.

Run both via the php-fpm container:

```bash
docker compose exec -T php-fpm composer translate-scan
docker compose exec -T php-fpm composer translate
```

## Crowdin — Manual Commands

Crowdin CLI runs **on the host** (not in the container) and is driven by `crowdin.yml`. Targets live in the `makefile` and work with the Crowdin branch named in `CROWDIN_BRANCH`, which defaults to the version of this git branch (`10.x`):

```bash
make crowdin-upload                # upload sources (.pot)
make crowdin-upload-translations   # upload translations (.po), approved on import, those equal to the source included
make crowdin-upload-all            # both, in the correct order
make crowdin-download              # download translations from Crowdin into .po
```

Rules:

* **One Crowdin branch per version.** Each release branch of git syncs with the Crowdin branch of the same name: `10.x` with `10.x`, `9.x` with `9.x`, and each sets its own default of `CROWDIN_BRANCH` in the `makefile`. Never upload the sources of one version into the branch of another: Crowdin drops the strings the upload lacks, and the other version loses their translations. A temporary feature branch syncs nowhere: its strings go up from the release branch once merged.
* **Sources first, translations second.** `crowdin upload translations` can only attach translations to strings that already exist in Crowdin, so new or changed msgids must be uploaded as `.pot` first. `make crowdin-upload-all` does this in order.
* Uploading sources and uploading translations are **separate commands** — `crowdin upload` alone only pushes sources and will not publish your `.po` edits.
* Do **not** run any Crowdin command on your own initiative. Uploading and downloading are outward-facing actions; run them only when explicitly asked.
* After `make crowdin-download`, always run `composer translate` to regenerate `.lng.php`, and review the `.po` diff before committing.

## Hard Rules for Generated Files

* **Never edit `.lng.php` files by hand** — they are generated from `.po` by `composer translate`. Any manual change will be lost.
* **Never edit `.pot` files by hand** — they are generated from sources by `composer translate-scan`.
* `.po` files are the only localization files that may be edited manually. Translate only the languages you were explicitly asked to; do not machine-translate the remaining languages on your own initiative.
* After changing a `.po` file, always run `composer translate` to regenerate the matching `.lng.php` and commit both together.
* When editing a `.po`, change **only the `msgstr` lines you are translating**. Do not reformat the file, rewrap lines, or reorder entries — tools like `polib` rewrite whole files by default and produce huge, unreviewable diffs.

## Languages of the CMS

The languages of the CMS are those of the Crowdin project, one code each: Crowdin's `%two_letters_code%` (`pt` is pt-BR, `es` is es-419, `sr` is sr-CS), except Chinese, written in two scripts — `zh-Hans` (zh-CN, simplified) and `zh-Hant` (zh-TW, traditional). Crowdin gives both `zh`, so `languages_mapping` in `crowdin.yml` names them apart, and every `files` entry carries it (`languages_mapping: *languages_mapping`). A language is installed by its `system/locale/<code>.ini` (`name` is the endonym in short form, `version`); the administrator enables the ones on offer in the panel, and the installer offers all installed. A language added to Crowdin also needs:

* the `.ini` above;
* its Open Graph locale in `SeoRuntime::LOCALES`;
* its code in `TextDirection::RIGHT_TO_LEFT` when it is written from right to left (the layouts read `app.is_rtl`, the installer `is_rtl`);
* its flag, `public/themes/default/assets/images/flags/<code in lower case>.svg` (from flag-icons);
* when flatpickr or CKEditor name it otherwise, or ship another script by default: the map in `themes/default/templates/components/date-picker-locale.twig` and in `themes/default/src/js/editor/translation.ts`;
* when a browser names it by a region or a script rather than the code: `BrowserLanguage`.

Its `.po` files arrive with `make crowdin-download`.

## Translation Functions

The scanner (and runtime) recognizes:

* `__('Text')` — current domain (module) translation.
* `d__('domain', 'Text')` — explicit domain, e.g. `d__('system', 'Page')`.
* `n__('One item', '%d items', $count)` — plural forms.
* `dn__('domain', 'One item', '%d items', $count)` — plural with explicit domain.
* `p__('context', 'Text')`, `dp__('domain', 'context', 'Text')`, `np__('context', 'One item', '%d items', $count)`,
  `dnp__('domain', 'context', 'One item', '%d items', $count)` — the same, under a context.

All eight work in PHP and in Twig alike, and both scanners collect them.

Rules:

* Write msgids in **English** — they are both the key and the fallback text.
* Use `sprintf`-style placeholders (`%s`, `%d`) instead of string concatenation, so translators can reorder words.
* Do not build sentences from fragments; a msgid should be a complete phrase.

## Texts an administrator writes per language

A short text of the database that has to follow the language of the visitor — the name of a set or
of a category — is one JSON column, `{"en": "Cats", "de": "Katzen"}`, cast to `array`:

* **Show** it with `Johncms\System\i18n\LocalizedText::pick()`: the language of the interface, then
  the default one of the site, then English, then any language it is written in.
* **Edit** it with `@admin/components/ui/localized-input.twig` and `AdminLanguageOptions::texts()`.
  Only the default language is required. A save replaces the texts as a whole, so that a language
  that is not in the form does not keep a name from before the rename.
* **Start** it from the messages of the module with `MessageTranslations::collect()`, which leaves
  out the languages that lack a translation. This happens once: translate the messages before the
  release, since later translations do not reach the texts already written.

A text that is searched, sorted by the database or has an address of its own needs a table of
translations instead.

## Contexts

A short msgid is one key for every place that uses it: `Close` on a dialog and `Close` on a
device in the list of sessions get the same translation, though most languages word them
differently. Do not work around it with a longer, "neutral" English phrase — give the string a
context:

```twig
<button>{{ p__('device', 'Sign out') }}</button>
<button>{{ p__('session', 'End') }}</button>
```

The `.po` then carries `msgctxt "device"` beside the msgid, and Crowdin shows the two as separate
strings. Rules:

* Use a context when the same short text (a button, a column, a status) means different things
  in different places. Leave the plain function for a phrase that is unambiguous on its own.
* The context names the thing the text is about, in English and lower case: `device`, `session`,
  `ban`. Translators see it, so it has to help them.
* The context must be a literal, like the msgid: a string under a context built at runtime is
  skipped by the scanner and can never be translated.
* A string with a context and the same string without one are two strings: changing a call from
  `__()` to `p__()` drops its existing translations, which have to be carried over in the `.po`.

## Markup inside a string

* A msgid may carry a tag when the sentence needs it (`'… <br> …'`, a link inside the text). The
  template prints such a string with `|raw` — that is what the filter is for.
* The opposite case is a bug: a **translation** that carries a tag its msgid does not have. With
  autoescape the tag reaches the page as text, and `|raw` is not the fix — the `msgstr` is. Find
  them with a scan for a tag in `msgstr` whose `msgid` has none.
* A translated string is never assembled from fragments around markup; keep the tag inside the
  msgid or pass the markup as a `%s` placeholder.

## Domains

* Each module has its own domain named after the module — the name alone, without the vendor (`forum`, `mail`, …) — with files in `modules/<vendor>/<module>/locale/`.
* The `system` domain (`system/locale/`) covers `system/src`, the templates of the default theme, `system/helpers.php`, `system/bootstrap.php` and the shared config files — see `ScanDomainResolver::coreDomains()`. Modules never write into it implicitly; a module string meant for `system` uses `d__('system', …)`.
* A module is scanned on its own once it has a `locale/` directory: the domain is its `alias` from `module.php`, the `.pot` goes to `<module>/locale/<alias>.pot`, and the sources are `src/`, `templates/` and `config/`. Anything else in the module (tests, vendor, demo, migrations) is not scanned. A module laid out otherwise lists its paths in `module.php` — `'translations' => ['sources' => ['src', 'lib/Widgets.php']]` — and the list replaces the default; a path leaving the module is refused. Modules installed through Composer (`vendor/`) are scanned only with `--module=`.
* A new module of the release therefore needs one registration besides its `locale/` directory: a `files` entry in `crowdin.yml` (`source: <domain>.pot`, `translation: %two_letters_code%.po`, `languages_mapping: *languages_mapping`) — without it the domain never reaches Crowdin.
* A module with a `.pot` but no `<lang>.po` falls back to English for that language. Adding a language means creating `<lang>.po` in the module's `locale/` directory.

## Adding / Changing Strings — Checklist

1. Add or edit the English string in code via `__()` / `d__()` / `n__()`.
2. Run `composer translate-scan` to refresh the domain's `.pot`.
3. If asked to provide a translation (usually `ru.po`): add the `msgid`/`msgstr` pair to that `.po` only.
4. Run `composer translate` to regenerate `.lng.php`.
5. Commit source changes together with the regenerated `.pot`, edited `.po`, and `.lng.php` files.
6. Push to Crowdin only if asked: `make crowdin-upload-all`.


## Deferred collection labels

Use `CollectionLabelDTO::translatableLabel('domain', 'English label')` with literal arguments
in module declarations. The scanner extracts it like `dgettext`; the DTO retains the original
message and domain. Never translate a declaration before persisting it. Dynamic runtime
translation uses `TranslatorFunctions::getTranslator()->dgettext($domain, $message)`;
source extraction comes from the declaration marker, not the model accessor.
