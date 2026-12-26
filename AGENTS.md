# AGENTS.md

> This file is about developing JohnCMS itself. If you are building a site on top of it, follow
> [`.github/release/AGENTS.site.md`](.github/release/AGENTS.site.md) instead: your code goes into a
> module or a theme of your own, not into the core.

## Purpose

This document guides contributors and automated agents when working in this codebase. Follow these rules to keep architecture and refactoring consistent.

## Topic Guides (read on demand)

Detailed rules live in `.agents/` — see `.agents/README.md` for how the agent tooling is
organised and which tools are supported. Before touching the listed area, READ the matching
guide first:

* Module layers, dependency rules, refactoring principles, repository rules → read `.agents/architecture.md`
* Actions with access checks (guard → context → action), exception mapping → read `.agents/access-guard.md`
* Paginated lists, page titles / meta description, canonical URLs, Open Graph and JSON-LD, translations of a page at addresses of their own (hreflang) → read `.agents/pagination.md`
* Caching values, cache tags and invalidation → read `.agents/caching.md`
* Changing the database schema, moving data, migrations → read `.agents/migrations.md`
* Adding comments to a module's objects, deciding who may read a discussion, mentions (`@login`) → read `.agents/comments.md`
* Rendering a user's text (posts, comments, articles), embedding media, adding a step to the content pipeline → read `.agents/content-pipeline.md`
* Resizing pictures, thumbnails, previews of an upload → read `.agents/images.md`
* Storing or deleting files, uploads, disks, the `files` table → read `.agents/storage.md`
* User input handling, output escaping in templates, sanitizing user HTML → read `.agents/escaping.md`
* Translations, `.po`/`.pot`/`.lng.php` files, `__()` strings → read `.agents/localization.md`
* Creating a new module (structure, autoload, DI, routes, templates) → read `.agents/new-module.md`
* Writing or changing a template or its styles (namespaces, environments, components, Bootstrap components), requests of a page's script and "who is online" → read `.agents/templates.md`
* Validating a form, adding a validation rule, messages of a rule → read `.agents/validation.md`
* Asking a form for a captcha, adding a captcha provider → read `.agents/captcha.md`
* Writing a test: the two suites, the harness of a functional test, accounts and fixtures, the tests of the scripts → read `.agents/testing.md`
* Adding or changing a system diagnostic check → read `.agents/system-checks.md`
* Making a release, changing what its archive holds → read `.agents/releasing.md`
* Self-review, when the user asks for it (architecture, security, PHP quality, localization) → read `.agents/review/README.md`

## Self-Review

After finishing an implementation task, **before reporting back to the user**, run only the
deterministic gate:

```bash
sh .agents/scripts/verify.sh
```

Fix what it reports. That is the whole automatic part.

The review checklists in `.agents/review/` (architecture, security, PHP quality,
localization) are **on demand only**. Do not start them — and in Claude Code do not launch
the `reviewer-*` subagents — unless the user explicitly asks for a review, for example with
`/review-self`. A full review costs several times more tokens than the implementation
itself, so the decision to spend them belongs to the user.

If a change looks like it would benefit from a review, finish the task, then say so in one
line and let the user decide.

## Project Context

JohnCMS is a multilingual CMS with a long-lived codebase that is gradually being refactored.

Tech stack:

* PHP 8.4.1+
* MySQL
* Bootstrap
* selective Vue components
* Vite
* Twig templates

## Project Structure

* `modules/` — application modules, one directory per vendor (`modules/johncms/<module>/`)
* `system/src/` — primary application code
* `themes/` — themes: templates and asset sources
* `config/` — configuration files
* `data/` — cache, logs, temporary files
* `public/` — the document root: `index.php`, `assets/`, `build/`, `themes/`, `upload/`
* `public/install/` — the installer, deleted after the site is up

## Core Principles

* Refactor in **small, safe steps** while preserving existing behavior; keep changes minimal and scoped, do not modify unrelated modules (full list in `.agents/architecture.md`).
* Inject services and repositories via interfaces; repository contracts live in Domain as `*RepositoryInterface`.
* Security: **escape on output, not on input** — never HTML-escape data when saving to DB (details in `.agents/escaping.md`).
* Always start Eloquent queries with `Model::query()->...`, never `Model::where(...)` directly.

## PHP Style Rules

* Always include `declare(strict_types=1);`
* Namespace must follow PSR-4 and match the directory structure.
* Import classes, interfaces, traits, enums, and attributes with `use` and reference their short names in PHP code and PHPDoc, including built-in classes such as `DateTimeImmutable` and `RuntimeException`. Reuse existing imports; resolve short-name collisions with descriptive aliases (`use Johncms\Modules\Installer as ModuleInstaller;`). Do not add redundant imports for names in the current namespace or global classes in files without a namespace. Keep fully qualified names in literal strings and template type annotations when their format requires them.
* Use 4-space indentation.
* Format nested configuration and declaration arrays by logical levels: put each entry of an expanded associative array on its own line, and align closing brackets with their opening level. Do not pack nested configuration into a single line merely because it fits the line-length limit. Short scalar lists and small, flat maps may stay on one line when readable.
* When editing a vertically aligned multiline associative array, align every `=>` in the affected array level to the longest key at that level. Re-align the whole level when adding, renaming, or removing a key changes that column. Align nested arrays independently. Whitespace-only changes within the affected level are part of the edit.
* If a function or constructor call uses any named argument, name **every** argument in that call, including required arguments. Do not mix positional and named arguments. Calls using only positional arguments may remain positional.
* Prefer fully named arguments for configuration-heavy DTO constructors. In expanded calls, put one argument on each line and use a trailing comma. Preserve the local vertical alignment of named argument values; do not align positional arguments as though they had omitted names.
* Apply these readability rules to new or changed code; do not reformat unrelated files or collapse existing readable formatting.
* Prefer one class per file.
* Use typed properties, arguments, and return types.
* Avoid redundant scalar casts (`(int)`, `(string)`, `(bool)`) when the type is already guaranteed by signatures or framework/API contracts.
* Use PHPDoc only when types cannot be expressed with native PHP types.
* Keep short, single-line PHPDoc on one line, for example `/** @var string $code */`. For multiline PHPDoc, put `/**` and `*/` on separate lines and each description or tag on its own line prefixed with ` * `; do not put text or tags on the opening line of a multiline block.
* Write all code comments, PHPDoc, and inline notes in English. This is a multilingual project reviewed by contributors from different countries, so English keeps comments accessible to everyone.
* Use constructor injection with property promotion.
* Prefer immutable design.
* Prefer `final` classes for new code.
* Do not change inheritance structure of existing classes unless explicitly required.
* Use `readonly` only for new immutable service or DTO classes.
* Do not introduce `readonly` to legacy classes during refactoring.
* Keep methods focused and reasonably short.
* Keep HTTP mapping logic in controllers only.
* If a caught exception variable is unused, omit it (e.g. `catch (EditVoteWrongDataException)`).

## Naming Conventions

Classes: `PascalCase`
Methods / properties: `camelCase`

Suffix rules:

* `*Controller`
* `*UseCase`
* `*DTO`
* `*RepositoryInterface`
* `*Command`
* `*Query`
* `*Handler`
* `*Mapper`
* `*Compiler`

## Error Handling

* Throw domain or application-specific exceptions for business failures.
* Do not silently swallow exceptions.
* Prefer guard clauses and early returns.
* Error messages should be actionable and specific.

## Commit Messages

Use **Conventional Commits**.

Format:

type(scope): subject

Examples:

refactor(home): extract homepage use case
fix(user): correct password validation

Rules:

* Use imperative English verbs.
* Keep commit subjects short.
* Use module name as scope when applicable.
* Omit scope for global changes.
* Include a short English body in every commit, separated from the subject by a blank line.
* Summarize the main changes in one sentence or up to three short bullets. Include the reason when it helps explain the change. Omit filler and details already covered by the subject.

## Pre-Commit Checklist

Before committing:

* Changes are scoped to the task.
* No unrelated files were modified.
* The verification gate passes — the lint, types and tests of the scripts (`npm run lint`, `npm run typecheck`, `npm test`), then style check, static analysis, tests and the Twig checks (`composer check`), the same list CI runs:

```bash
sh .agents/scripts/verify.sh
```

Fix style violations with:

```bash
docker compose exec -T php-fpm composer cs-fix
```

* If the user asked for a self-review, its findings were addressed (see `.agents/review/README.md`).
* UI build succeeds if frontend code was changed.
* Services and repositories are injected via interfaces.

## Documentation

* `docs/` — documentation of the current version, published at `johncms.com/docs/`. Not shipped with the CMS (`export-ignore`).
* File names must be in English (e.g. `getting-started.md`), not transliterated Russian.
* When adding or removing pages, always update `docs/SUMMARY.md` to reflect the change.
* The documentation is built with VitePress: use its containers (`::: info`, `::: tip`, `::: warning`, `::: danger`) for notes and `::: code-group` with ```` ```php [path/to/file.php] ```` for a titled code block. GitBook tags (`{% hint %}`, `{% code %}`) are not supported.
* Russian is the source language, at the root of `docs/`. The English translation lives in `docs/en/` with the same file names and its own `docs/en/SUMMARY.md`, which lists only translated pages; the site pairs a page with its translation by path.
* Every English page starts with front matter naming the text of the Russian page it was translated from: `source: <hash>`, the git hash of that page's content. When you update a translation, bring it in line with the Russian page and set `source` with `npm run docs:source -- docs/en/<page>.md`, in the same commit. A Russian page whose text no longer matches `source` gets a "may lag behind" banner on its translation. `npm run docs:check` (part of the verification gate) fails on a missing or unknown `source`.
* An English page links an untranslated page at its Russian path (`../../basics/caching.md`) and says "(in Russian)" after the link.

## Docker Command Policy

* Run all `php` and `composer` commands inside the `php-fpm` Docker container.
* Use `docker compose exec -T php-fpm <command>` from the repository root to target the container: Compose finds it by the service name, whatever `COMPOSE_PROJECT_NAME` is.
* Do not rely on host PHP/Composer versions for checks, tests, or dependency operations.
