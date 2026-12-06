# Tests

Two suites of the PHP code, run by the same command (the scripts of the themes have their own,
see [Scripts](#scripts)):

```bash
docker exec $(docker ps -q -f name=johncms.php-fpm) composer test            # both
docker exec $(docker ps -q -f name=johncms.php-fpm) composer test:unit       # tests/Unit
docker exec $(docker ps -q -f name=johncms.php-fpm) composer test:functional # tests/Functional
```

Neither needs a server or an installed site: both run against SQLite in memory, which is why
CI runs them. The functional suite renders real pages, so the assets have to be built once
(`npm run build`) — a layout asks Vite for the entry point of its theme, and without the
compiled bundle every page fails on the missing manifest.

### Xdebug

The container loads Xdebug, which slows PHP down about twice over. The composer scripts of the
checks (`test*`, `cs-check`, `cs-fix`, `check`) switch it off with `XDEBUG_MODE=off`, and
`test:coverage` turns it on for coverage only. To step through a test in a debugger, run PHPUnit
directly with the mode you need:

```bash
docker exec -e XDEBUG_MODE=debug $(docker ps -q -f name=johncms.php-fpm) vendor/bin/phpunit --filter <test>
```

### In parallel

The composer scripts run the suites through ParaTest, one process per core: the unit suite first,
then the functional one. The two never share a process — a unit test that boots a database of its
own replaces the global connection, and a functional test after it would find no tables.

Every worker boots the application once and takes test files as they come, so:

* a helper class lives in a file of its own, never inside another test file — it would load only
  in the worker that happened to run that file first;
* against MySQL every worker gets a database of its own: `johncms_test` from
  `TEST_DATABASE_URL` becomes `johncms_1_test`, `johncms_2_test` and so on (`TEST_TOKEN`).

A single test, or a debugger session, still goes through PHPUnit itself:
`vendor/bin/phpunit --filter <test>`.

### Order

Tests run in random order. A failure that only some orders produce comes from process state a
test relies on without setting it — a static property, `ConfigRepository`, the trusted proxies of
`Request`. The seed is printed at the top of the run; repeat it with
`vendor/bin/paratest --testsuite <suite> --order-by=random --random-order-seed=<seed>`, and make the
test set that state in `setUp()` itself.

### The installer

`InstallerTest` installs a site from scratch: it serves `public/` with the built-in server of PHP,
goes through the steps of the installer as a browser would, then opens the home page and the panel
as the administrator the installer created. The installer writes `config/autoload/*.local.php` and
works with MySQL only, so the test needs a fresh checkout and `TEST_DATABASE_URL`, and skips itself
anywhere else — the checkout of the stack included. CI runs it on every server of the matrix.

To run it locally, give it a checkout of its own:

```bash
git worktree add /tmp/johncms-install HEAD
cp -r vendor /tmp/johncms-install/ && cp -r public/build /tmp/johncms-install/public/
docker run --rm --network johncms_app_network -v /tmp/johncms-install:/app -w /app \
    -e TEST_DATABASE_URL=mysql://root:password@mariadb:3306/johncms_install_test \
    johncms-php-fpm composer test:install
git worktree remove --force /tmp/johncms-install
```

### Coverage

CI measures line coverage on every push and lists it by area in the summary of the run, the least
covered first. It is a map of where tests are missing, not a threshold. The same table locally:

```bash
docker exec $(docker ps -q -f name=johncms.php-fpm) composer test:coverage
```

The report stays in `data/cache/coverage.xml`. To see which lines a test misses, open the HTML
report in a browser:

```bash
docker exec -e XDEBUG_MODE=coverage $(docker ps -q -f name=johncms.php-fpm) \
    vendor/bin/phpunit --coverage-html=data/cache/coverage-html
```

### Against MySQL

CI runs the functional suite once more against MySQL 5.7 and 8.4 and MariaDB 10.2 and 11. Point
it at the MariaDB of the stack to do the same locally:

```bash
docker exec -e TEST_DATABASE_URL=mysql://root:password@mariadb:3306/johncms_test \
    $(docker ps -q -f name=johncms.php-fpm) composer test:functional
```

The password of root is `DB_PASSWORD` from `.env`. The suite drops the database it is given and
builds the schema anew, which is why `FunctionalDatabase` refuses a name that does not end in
`_test`.

MySQL commits the open transaction before DDL and TRUNCATE, and what a test wrote until then
would stay for every test after it. The harness fails such a test instead: a page or a test that
alters a table during a request does not belong in the suite as it is.

## Unit

One class, its collaborators doubled. A test that needs tables boots a database of its own:

```php
use Tests\Support\BootsInMemoryDatabase;
use Tests\Support\RunsMigrations;

$this->bootDatabase();
$this->migrate('forum', 'initial_schema'); // a source, optionally single migrations of it
```

Ask for the migrations the test depends on rather than for all of them — the list says what it
is about.

## Functional

Extend `Tests\Functional\FunctionalTestCase`. It boots the application once per process,
builds the schema with the migrations of the core and of every module, seeds the system roles,
and rolls back a transaction after every test — nothing has to be cleaned up by hand.

A request goes through `Kernel::handle()`, the real router, the real middleware and the real
templates:

```php
$response = $this->handleRequest('/admin/news', cookies: $this->actingAs($user));
```

`actingAs()` opens a real session and answers with the cookies to drive requests with, so the
visitor is authenticated the way a live one is.

A form that posts carries the CSRF token the page put into it, and the check refuses it otherwise:

```php
$response = $this->handleRequest('/guestbook', 'POST', $this->withCsrfToken(['text' => 'Hello']));
```

Posted by a signed-in visitor, the two come together:

```php
$response = $this->postForm('/admin/users/' . $member->id . '/edit', ['name' => 'Gollum'], $supervisor);
```

A setting a test needs changed is changed for that test alone, and put back however it ends — the
settings belong to the process, and a value left behind answers every test after it:

```php
$response = $this->withConfig(['johncms' => ['karma' => ['on' => 1]]], fn (): Response => $this->handleRequest('/'));
```

### The visitor

`Tests\Support\FunctionalUserFactory` writes the account, and the test says what it may do:

```php
FunctionalUserFactory::create();                                   // an ordinary account
FunctionalUserFactory::createWithPermissions([NewsPermissions::MANAGE]); // exactly this permission
FunctionalUserFactory::createSupervisor();                         // the staff, allowed anything
```

Never look for an account, a category or a file that an installation happens to have: the
database of a test is empty apart from what the test itself writes.

### Other rows

`Tests\Support\Fixture::insert('library_texts', ['name' => 'An article'])` writes a row into
any table and fills in the columns the test did not mention. The tables of 9.x are full of NOT
NULL columns without a default, and naming them all would bury the two that the assertion is
about.

### Every page

`RouteCrawlTest` opens every GET route that needs no placeholder filled as a guest, as a member
and as the staff. Every page must answer without a server error, finish the document it starts
and put the CSRF token into each form that posts; the panel must let nobody in but the staff, and
the staff must be refused nothing. The list comes from the router, so a new page is covered with no
change to the test.

A page that fails there is a bug of the page. Isolate engine-specific diagnostics behind a probe:
the system check page skips MySQL-only checks for SQLite and is crawled on both databases.

When a request answers 500, `handleRequest(..., catch: false)` hands the test the exception the
kernel would have logged.

## Scripts

The scripts of the themes have checks of their own. They run on the host — the php-fpm image has
no Node — and `verify.sh` runs them before `composer check`:

```bash
npm run lint        # ESLint (eslint.config.js): mistakes only, the formatting is left alone
npm run typecheck   # TypeScript
npm test            # Vitest, tests/js; npm run test:watch runs it again on every change
```

### Types

The scripts are moving to TypeScript one file at a time. A new script is written in TypeScript;
a script that is changed anyway may move with its change, its tests first. `npm run typecheck`
checks both kinds:

* `tsconfig.json` — the `.ts` files, strict. A part of the markup a script cannot do without is
  found with `required(root, selector, HTMLButtonElement)` (`src/js/dom.ts`), which says what is
  missing instead of failing on null later.
* `tsconfig.js.json` — the `.js` files left, read with their JSDoc, not strict. Four admin
  scripts that read the fields of their forms by name start with `// @ts-nocheck`: the mark goes
  when the file is typed.

In both:

* An element takes its type from the selector it was found by
  (`themes/default/src/types/dom.d.ts`): name the tag where the markup has it —
  `details[data-site-popover]`, `form[data-mail-composer]`, `template[data-…]` — and the script
  gets `open`, `elements`, `content` without a word more. A selector without a tag gives an
  `HTMLElement`; anything else is a cast: `form.elements.namedItem('text') as HTMLTextAreaElement`,
  in JSDoc `/** @type {HTMLTextAreaElement} */ (form.elements.namedItem('text'))`.
* The target of an event is an `EventTarget`: `(event.target as Element).closest(…)`.
* What the scripts find on `window` — jQuery, axios, Prism, the captchas — and the event of the
  live list are declared in `themes/default/src/types/globals.d.ts`.

### Tests

Each file of `tests/js` runs in a page of its own (happy-dom).

* A script sets itself up on the markup as it loads. The test puts the markup on the page first,
  with the data attributes the template gives it, then imports the script, in `beforeAll`: one
  import per file, since its handlers stay on the document.
* The server is `fakeServer()` (`tests/js/support/server.js`): `fetch` answers with what its
  handler returns and every request is kept. Assert what the script sent — the address, the
  method, the headers, the fields — and what the page shows after the answer; `settle()` lets
  the answer and what the script does with it run.
* A script with a timer, the poll of the chat, takes fake timers for `setTimeout` alone and waits
  with `setImmediate` (`mail-chat.test.js`).
* What the test is not about — CKEditor, the dialog of Bootstrap — is replaced with `vi.mock`.
* A plugin of the editor is tested in a real CKEditor, which runs in happy-dom: `ClassicEditor.create()`
  on a textarea with the plugins the test needs and `licenseKey: 'GPL'`, the model read with
  `_getModelData`, typing done with the `insertText` command (`smiley-editing.test.js`). Take the
  plugins the editor of the site has: one more can change what the plugin does.
* happy-dom lays nothing out: sizes and positions are zero. A script that reads them gets a stub
  of `getBoundingClientRect`; how a page looks is not tested here.
* Where happy-dom differs from a browser, `tests/js/support/setup.js` corrects it. A test that
  fails only for that is fixed there, not in the script.

## Before changing untested code

Most of the legacy modules have no tests of their own. Before refactoring one, write tests that
pin what it does now — the pages a visitor gets, the statuses, the redirects, the rows a form
writes, the messages it shows — and commit them on their own, ahead of the refactoring:

```
test(library): record the current behaviour before moving the controllers
refactor(library): ...
```

They describe what the code does, not what it should do: an odd answer is pinned as it is, with a
comment saying so, and changed by a commit of its own that says why. Then the refactoring is
checked by tests written before it, which is the only way a test says the behavior was kept.

`LegacyValidatorCharacterizationTest` is an example: its cases name a rule and its options rather
than the engine, so the same cases accepted the engine that replaced it.

## What not to assert

* The page title across two requests in one test — `Render` still keeps it in process state.
* Anything MySQL answers differently from SQLite: a functional test has to pass on both, so a
  full-text search or a collation-dependent order belongs to a test that does not need a database
  at all.


The functional harness records its applied migrations and uses an isolated `updates.state_file`
completion marker. It must never read or overwrite the developer site's update marker. Tests
that exercise DDL hooks use isolated processes and a separate disposable database, outside the
per-test transaction; `NewsStorageUpdateTest` demonstrates the pattern.
