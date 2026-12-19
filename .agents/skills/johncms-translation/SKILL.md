---
name: johncms-translation
description: Translate or review JohnCMS gettext PO files for supported non-English locales while preserving meaning, terminology, and PO structure.
---

# JohnCMS translation

Use this skill when translating or reviewing JohnCMS `.po` files. Read [the localization guide](../../localization.md) first for repository workflow, generated files, language setup, and Crowdin boundaries.

## Language profiles

The conventions of each target locale are:

| Locale | Language and convention |
| --- | --- |
| `de` | German; address the user with `du`. |
| `fr` | French; use the standard polite `vous` form. |
| `es` | Latin American Spanish (`es-419` in Crowdin); use neutral wording understood across the region, `tú` and `ustedes`, never `vos` or `vosotros`. |
| `it` | Italian; use standard contemporary Italian and `tu`. |
| `pt` | Brazilian Portuguese (`pt-BR`); use `você` consistently. |
| `nl` | Dutch; use standard Netherlands Dutch and `je`. |
| `pl` | Polish; use standard contemporary Polish and informal second-person address where the UI addresses the user directly. |
| `uk` | Ukrainian; use `ви` in lower case. |
| `ro` | Romanian; use the polite plural and write the diacritics. |
| `tr` | Turkish; use `siz`. |
| `id` | Indonesian; use `Anda`. |
| `vi` | Vietnamese; use `bạn`. |
| `zh-Hans` | Simplified Chinese (`zh-CN`); use `您` and the vocabulary of mainland China. |
| `zh-Hant` | Traditional Chinese (`zh-TW`); use `您` and the vocabulary of Taiwan. |
| `lt` | Lithuanian; use `jūs`. |
| `ar` | Modern Standard Arabic; prefer neutral wording over gendered address. |
| `fa` | Persian; use `شما`. |
| `et` | Estonian; use `sina`. |
| `sr` | Serbian in Latin script, ekavian; use `vi`. |
| `kk` | Kazakh in Cyrillic script; use `сіз`. |
| `uz` | Uzbek in Latin script; use `siz` and write `oʻ`, `gʻ` with `ʻ` (U+02BB). |
| `ky` | Kyrgyz in Cyrillic script; use `сиз`. |
| `az` | Azerbaijani in Latin script; use `siz`. |
| `tk` | Turkmen in Latin script; use `siz`. |
| `ka` | Georgian; use `თქვენ`. |
| `bn` | Bengali as written in Bangladesh; use `আপনি`. |
| `hi` | Hindi in Devanagari; use `आप`, and the English term where it is what Indian users read in software. |
| `ur` | Urdu as written in Pakistan, in Arabic script; use `آپ` and Western digits. |
| `th` | Thai; use `คุณ` and neutral wording without the gendered polite particles `ครับ` and `ค่ะ`. |

A profile does not mean the language is installed: `nl` has no files in the repository yet. When `system/locale/<locale>.ini` does not exist, do not create the files yourself: say so and point to "Languages of the CMS" in the localization guide.

Do not translate into English. If a requested locale is not listed, ask which regional variety and form of address to use before translating. Follow any more specific project terminology already established in that locale's files.

## Sources and translation quality

- Treat the English `msgid` as the primary source of meaning; the project has no `en.po`.
- Most entries carry no `msgctxt`, so a short string (`Close`, `Read`, `Time`) is ambiguous on its own. Open the code its `#:` reference points to before translating it, and all of the references when there are several.
- Decide what a short string is before translating it: a button or action, a heading, a status, a reason in a log; a noun or a verb; a duration or a time of day. Compare the result with the Russian translation: when the two differ in meaning, check the code again.
- Read and translate complete PO entries, not physical lines. A `msgid` may continue across several quoted lines; join all of them before translating, include every sentence, and preserve intentional `\n` paragraph breaks in `msgstr`. Never treat the first physical segment as the whole message.
- Use Russian translations as additional context for ambiguous wording and technical terms; do not let them override clear English meaning.
- Treat existing target-language translations as a draft: correct inaccurate, awkward, or contextually wrong text, while preserving correct, natural wording.
- Write natural, professional product-interface language for JohnCMS: a CMS with forums, user profiles, an administration panel, and web development features.
- Keep terminology consistent across the project. Read `references/<locale>.md` next to this file before translating, when it exists, and check existing translations in the target locale before introducing a term. Add a new recurring term to the glossary's "Proposed terms", with its context when the translation depends on it. Its "Corrections" win over the existing translations; its "Proposed terms" are a starting point, not a rule. Never move a term to "Settled terms" yourself, a term you chose included: a term is settled when the user or a native speaker confirms it. Suggest the move in your report instead.
- Correct grammar, spelling, meaning, and literal calques. Do not rewrite correct translations solely for personal stylistic preference.
- Check every plural form against the meaning and context of the string and the locale's PO `Plural-Forms` header. Preserve the existing plural structure and fill each `msgstr[n]` appropriately; never assume German or English plural rules apply to another locale. When both the `msgid` and the `msgid_plural` carry the placeholders, every form keeps them, `%d` included, even a form that serves a single number, such as the Arabic forms for 0, 1 and 2: a counter stays a counter. When only the `msgid_plural` carries `%d` (`Show one more reaction` / `Show %d more reactions`), a form that serves exactly one number may write that number in words, as the source does; a form that serves several numbers keeps `%d`. Where a noun stays in the singular after a number, as in Turkish, the forms may read the same: `%d dosya` twice is correct, not an omission.
- `msgstr[0]` sets the form of the counted noun, not of every word in the sentence. The verb agrees with its whole subject: in `<b>%2$s</b> and %1$d more reacted` the subject is the named person and the others, so a language that marks number keeps the verb in the plural in `msgstr[0]` too.
- Translate independently. Do not use Google Translate, DeepL, or other third-party machine translation services.

## Preserve the PO file

- Do not change English `msgid` values, contexts, comments, technical identifiers, or entry order.
- Do not delete entries or change PO structure. Always compare the `.po` with its `.pot`: the strings it lacks stay in English on the site. When asked to translate a whole file or locale, add them: copy each entry from the `.pot` with its comments, next to the same neighbours, and translate it. Otherwise only report them.
- Do not remove or alter HTML tags, placeholders (`%s`, `%d`, `%1$s`, `%min%`, and similar), or technical syntax. The one exception is word order: when the sentence needs the `sprintf` values in another order, number all of them by their position in the `msgid`. `%s of %d` becomes `%2$d … %1$s`; never swap plain placeholders and never mix plain and numbered ones.
- A placeholder's value is not known in advance, so an ending cannot agree with it. Do not attach a case ending, a possessive or a postposition to a placeholder (`%s'yi`, `%s-ში`), and do not put the value in a case it will not be in: carry the ending on a known word (`%s adlı dosyayı sil`), or set the value apart as a label (`Alıcı: %s`). This matters most in the Turkic languages, Georgian, Estonian, and the Slavic and Baltic ones.
- Preserve the exact spelling of commands, parameter names, paths, APIs, and code examples.
- In existing entries change only the `msgstr` values being translated. Do not reformat, rewrap, or reorder the file.
- Handle every `msgstr[n]` separately and preserve its correspondence with the `Plural-Forms` header.

## Workflow

- Work through complete PO entries in sequential batches and account for every entry in scope; never split an entry across batches.
- After each batch, compare translations with the English source and Russian context; check terminology, grammar, placeholders, markup, and plural forms.
- When the file is translated, make a separate pass over the short strings, those of up to five words. List each with its English text, its Russian text, its translation and its role in the code, and read the list row by row: a row where the Russian names another action, state or part of speech than the translation is an error until the code proves otherwise. `Registered on the site`, for one, is what a visitor is doing now, and `Do not answer this comment` is a button that cancels a reply. Check the strings that were translated before as well.
- Then read the translations without the English, as a user of the site would: each must read as the interface of an application written in that language. Rewrite calques, awkward constructions and word choices that sound translated. Keep natural wording even when it follows the English word order.
- Use scripts only to process files and check deterministic invariants. Formulate translations yourself.
- Check the result with the script below. It takes locales or `.po` files and exits with an error on missing or empty strings, a wrong number of plural forms, and placeholders, tags or line breaks that differ from the source. Fix the errors in the scope of the task and report the rest.

  ```bash
  docker compose exec -T php-fpm php .agents/scripts/check-po.php modules/johncms/forum/locale/de.po --terms
  ```

- `--terms` lists the strings translated differently across the modules. Read it as a list of questions: unify the accidental differences in the files in scope, keep those the context explains (`Message` is a post in the forum and a letter in the mail), and report those in other files.
- Review `git diff` of the `.po`: only `msgstr` lines may change, apart from the missing entries you added.
- After editing a `.po`, follow `.agents/localization.md` to regenerate the corresponding `.lng.php` in the php-fpm container. Never edit generated `.lng.php` files by hand.
- Do not run Crowdin commands unless explicitly asked.
- Run `sh .agents/scripts/verify.sh` before reporting a completed implementation task, as required by the repository instructions.
