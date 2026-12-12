# Architecture & Repositories

## Module Layers

Typical module layers:

Application

* controllers
* DTOs
* use cases
* handlers

Domain

* entities
* enums
* interfaces
* pure services

Infrastructure

* repository implementations
* adapters

## Dependency Rules

What of this is about dependencies between classes is checked by PHPStan on every run, through
phpat: `tests/Architecture/ArchitectureTest.php` holds one rule per paragraph below. A finding names
the rule it breaks. The dependencies the code already had when a rule arrived are in
`phpstan-baseline.neon`; paying one off is removing it from there, and adding one to it needs the
same reason as any other growth of the baseline.

* Prefer **Application → Domain** dependencies.
* Controllers and use cases must not depend on infrastructure details.
* Repository contracts must be defined in **Domain** as `*RepositoryInterface`.
* Implement repository contracts in **Infrastructure**.
* Inject interfaces into services, use cases, and controllers.

### The core never depends on a module

`system/src/` may not reference a class of a module. A module can be switched off, and the
container is compiled from the modules that are loaded: a core service autowired against
`Johncms\Modules\Forum\…` stops the whole site from booting the moment the forum is switched off,
with an error about a service that does not exist.

That applies to console commands as well, and it is where the rule is easiest to break:
`forum:cleanup-orphan-files` used to live in `system/src/Console/Commands` and take a use case of
the forum. **A command that works on the data of a module belongs to that module** —
`modules/<vendor>/<module>/src/Application/Console/` — and is registered by the `services.php` of
the module, which already tags every `Command` it declares.

The other direction is allowed and normal: a module depends on the core.

**Between modules the cost is the same.** A module that autowires a service of another module
cannot be switched on without it, so it says so in the `requires` of its `module.php`, which is
what keeps the other one from being switched off under it. A module may depend on the core, on a
system module (`'system' => true`, always on) and on the modules it requires — on nothing else.
Where a module legitimately extends another, the better way in is a tagged extension point, not a
constructor argument: the core declares the contract, the module that has something to show
implements it, the module that shows it collects what the container tagged. The menus, the
notifications, the place of a visitor and the blocks of the home page work this way — see the table
of extension points in `.agents/new-module.md`.

### HTTP types stay in the HTTP layer

* HTTP request/response types (`Johncms\Http\Request`, `Response`, and the framework
  types they extend) are allowed **only in controllers, middleware and the HTTP layer itself**
  — `system/src/Http/` (the kernel, `RequestPathNormalizer`, `ResponseNormalizer`,
  `ExceptionResponseFactory`, pagination) and the router. Turning a request into a response is
  what those classes are for; the rule exists to keep HTTP out of everything else.
* Application and Domain must not reference them. Do not accept a `Request` in a use case,
  DTO, service, or repository, and do not leak an HTTP upload type (e.g. PSR-7
  `UploadedFileInterface`) past the controller — map it to a plain DTO first.
* Controllers translate HTTP into calls on the layers below and translate the result back
  into a response; the HTTP mapping lives there and nowhere else.

### How a class gets the current request

Controllers are container singletons, so a request stored in one outlives the request it belongs
to: in a worker runtime every later cycle would be answered with the first request of the process.

* **A controller takes `Request` as an argument of the action** — never in the constructor, never
  in a property. Only the actions that actually read the request take it; form and confirmation
  actions keep their signatures. `ActionInvoker` resolves the request by type and the route
  parameters by name, so the order is free; existing actions put the request first.
* **A private helper of a controller receives the request as a parameter.** Passing it down the
  call chain is the point; storing it in a property to save the parameter reintroduces the leak.
* **The request does not exist as a service** — `di(Request::class)` and
  `$container->get(Request::class)` throw. The only ways to it are the action argument and the
  stack below.
* **A template gets facts, not the request.** Facts about the visitor and the page arrive in the
  `app` global (`app.user`, `app.locale`, `app.is_home_page`, `app.csrf_token`), which is a thin
  object over `RequestStack`; everything else comes from the controller as data. A template
  reaches neither for the request nor for the container.
* **A service that outlives the request** and needs a fact about it has three options, in order of
  preference: take the fact as a parameter (a string address, a host — see `ClientInfoDTO`); take
  the `Request` as a parameter of the method that reads it, when a whole set of fields is needed;
  or read it from `Symfony\Component\HttpFoundation\RequestStack`. The stack is the last resort and
  is allowed **only in `system/src/`** — in a module's Application layer it is the same hidden
  capture in a different shape. It earns its place when the callers number in the dozens and their
  actions have no request to pass (`PaginationFactory`, `ColorScheme`, `Environment`).
* A shared service that caches anything per request implements
  `Symfony\Contracts\Service\ResetInterface`; the container tags it and the kernel resets it at the
  start of every cycle.

## Refactoring Principles

Refactor in **small, safe steps** while preserving existing behavior.

Guidelines:

* Pin the behavior first: code without tests gets characterization tests before it is changed
  (`.agents/testing.md`, "Before changing untested code").
* Extract logic into use cases or services.
* Move database logic out of controllers.
* Introduce repository interfaces when persistence is involved.
* Avoid large rewrites.
* Keep changes minimal and focused.
* Do not modify unrelated modules.
* Do not introduce new architecture or patterns unless they already exist in the codebase.
* Prefer modifying existing code over introducing new abstractions.
* Do not change public APIs or method signatures unless required by the task.

## Repository Rules

* Keep repositories thin: repository methods should only build and execute data queries.
* Repositories must not contain business rules, access checks, URL/place parsing, or HTTP/presentation logic.
* Complex decision logic (domain branching, post-filtering in PHP, cross-entity interpretation) belongs in Application use cases or Domain services.
* Prefer SQL/query builder expressions (joins, subqueries, `exists`, `where`) over loading broad datasets and filtering in PHP.
* Repository methods should return query results; UI-oriented mapping and formatting must be done outside repositories.
* If a repository method needs non-trivial loops, regex parsing, or deep condition trees, move that logic out of the repository.
* Prefer model query builder `get()` in repositories and return typed collections when downstream code needs model fields, mutators, and IDE autocompletion.
* Use `toBase()` only when raw DB rows are explicitly required; do not mix model and raw-row contracts in the same repository API.
* Always start queries with `Model::query()->...` instead of `Model::where(...)` directly — `::query()` returns a typed `Builder<Model>` that gives correct IDE autocompletion.

### Method naming: `find*` vs `get*`

Follow the existing convention across modules:

* `find*` — single-entity lookup that **may return `null`**: `findById(int $id): ?User`, `findContact(...): ?Contact`.
* `get*` — returns a **guaranteed** value or a `Collection` (never a bare `null` for a missing single entity): `getContacts(): Collection`, `getBlocklist(): Collection`.

Rule of thumb: if the return type is `?Entity`, name it `find*`. The use case decides what a missing result means (e.g. throw a `*NotFoundException`).


## Collection owner lifecycle handlers

Use `CollectionLookupApiInterface` for declaration identity inside a collection change handler.
Injecting the full write API there creates a cycle through the dispatcher and its tagged handlers.
Related owner writes use `CollectionItemRelationsApiInterface` to serialize with item deletion;
`publishedOnly: true` checks the publication policy using current reads inside the transaction.
Owner cleanup checks shared file references inside its cleanup transaction, through
`CollectionFileReferencesApiInterface`. See `docs/modules/collections.md`.

Another module reaches the collections only through what they publish: `Application\Api`, its
DTOs and exceptions, `Application\Extension`, `Domain\Query` and `Domain\Enums`. Their services,
use cases, repositories and models are internal; what a module misses goes into the API.
`testCollectionsAreReachedThroughTheirPublishedContracts` holds this.
