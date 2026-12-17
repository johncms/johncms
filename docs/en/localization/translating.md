---
source: d31e7adf42
---

# Translating JohnCMS into other languages

JohnCMS is a multilingual CMS. The developers do not know every language in the world, so people who know other languages need to help with translations to keep the system multilingual. We have tried to make the translation process as simple as possible.

There are two ways to contribute:

1. **Through Crowdin** — translate in a browser, with no programming skills required. Suitable for most translators.
2. **Through a GitHub pull request** — edit `.po` files in the repository. Suitable for people who work with Git and tools such as Poedit.

Developers synchronize translations between Crowdin and the repository manually, so both methods are equivalent. Choose whichever is more convenient.

## Method 1: Translate through Crowdin

To contribute a translation, follow these steps.

Go to [translate.johncms.com](https://translate.johncms.com/).

Sign in to the site. If you already have a Crowdin account or are registered with Facebook, Google, Twitter, GitHub, or GitLab, click **Log in**. A sign-in window will let you enter your account name and password or sign in through one of these services. If you do not have an account, click **Sign up** and register.

![Login page](<../../.gitbook/assets/image (3).png>)

After signing in, select the language you want to translate the system into from the language list.

![Language list](<../../.gitbook/assets/image (8).png>)

If the language you need is not listed, it can be added; see [Adding a new language](#adding-a-new-language) below.

After you select a language, this page appears:

![Translation list](<../../.gitbook/assets/image (4).png>)

The page lists translations for the system modules and the percentage of phrases already translated.

Select a module to translate. This opens a page with a list of phrases:

![Phrase list](<../../.gitbook/assets/image (9).png>)

The left side shows the phrases to translate. The center shows the translation and information about which files contain the phrase (**context**). To see how the phrase is translated into other languages, expand **OTHER LANGUAGES**. There are also automatically translated options (**TM and MT Suggestions**); select one if it is suitable. If none of the suggestions works, enter a translation in the input field and click **Save**. After saving, the next phrase in the current module opens automatically.

When you finish translating a module, return to the module list by opening the menu in the upper left and selecting **Quit Editor**. You can then translate other modules in the same way.

Developers review your translations and add them to the CMS. They become available to everyone in a later update.

## Method 2: Translate through a GitHub pull request

If you prefer working directly with files, translate in the repository and submit your changes in a pull request.

Translations use the gettext `.po` format:

* `system/locale/<language>.po` — system phrases (core and shared templates)
* `modules/<vendor>/<module>/locale/<language>.po` — phrases for a specific module, for example `modules/johncms/forum/locale/de.po`

Steps:

1. Fork the [johncms/johncms](https://github.com/johncms/johncms) repository and create a branch.
2. Open the required `.po` file in a translation editor such as [Poedit](https://poedit.net/), Lokalize, Gtranslator, or a text editor. Specialized tools are more convenient: they show the source phrase, translation, and plural forms.
3. Translate the phrases and save the file.
4. Submit a pull request with the changed `.po` files.

Important points:

* **Edit only `.po` files.** `.lng.php` files are generated automatically from `.po` files (with `composer translate`), and `.pot` files are templates generated from source code. Do not edit them manually. If a pull request contains only `.po` files, developers will rebuild the `.lng.php` catalogs.
* Do not change source phrases (`msgid`); only `msgstr` is translated.
* Keep placeholders (`%s`, `%d`) and HTML tags from the original; otherwise, the system cannot insert values.
* After a pull request is accepted, developers upload the translation to Crowdin manually, so the two methods do not conflict.

## Adding a new language

If the language you need is not in Crowdin or the repository, contact the developers in any convenient way (for example, at [info@johncms.com](mailto:info@johncms.com)) and tell them its name. They will add it.

For a translation to be included in the distribution, it must cover at least 50% of the phrases.
