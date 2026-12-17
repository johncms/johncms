---
source: eef79fa0cc
---

# Fixing translation errors

Translations can contain errors because they are made by different people with different levels of proficiency. If you find an error, you can contribute by fixing it.

There are two ways to do this:

* **Through Crowdin** — directly in a browser, as described below.
* **Through a GitHub pull request** — edit the relevant `.po` file (`system/locale/<language>.po` or `modules/<vendor>/<module>/locale/<language>.po`) and submit a pull request. See [Translating JohnCMS into other languages](translating.md) for details.

To fix a translation through Crowdin, open [https://translate.johncms.com/](https://translate.johncms.com/), sign in, and select the language. A module selection window will open.

![List of modules for translation](<../../.gitbook/assets/image (10).png>)

Select the module with the error. The left side of the page will show a list of English phrases.

![List of phrases for translation](<../../.gitbook/assets/image (7).png>)

There is a search field above the list. You can search for a phrase in English or in the language you are translating into. Enter the phrase and select it from the results if there is more than one.

In the center of the page, you will see its approved translation, if one exists, and a list of automatically generated translations. Enter a translation or select one of the suggestions, then click Save.

An administrator must approve your translation. Once approved, it will be included in the JohnCMS distribution and/or released in a language pack update.
