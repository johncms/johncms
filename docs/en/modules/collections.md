---
source: d7632b2a79
---

# Collections: PHP API

A collection stores the basic properties of an item and additional fields. To write data, use
`Johncms\Modules\Collections\Application\Api\CollectionsApiInterface` through DI. The consuming module
declares a dependency on `johncms/collections` in `requires.modules` in its `module.php`.

## Creating and updating

```php
use Johncms\Modules\Collections\Application\Api\CollectionsApiInterface;
use Johncms\Modules\Collections\Application\DTO\CollectionItemFormDTO;

$form = new CollectionItemFormDTO(
    collectionId: $collectionId,
    sectionId: null,
    code: 'Release.V10+RC_1',
    name: 'Release',
    active: true,
    activeFrom: '2026-11-02T12:30',
    activeTo: null,
    sort: 100,
    previewText: '<p>Preview</p>',
    detailText: '<p>Content</p>',
    values: ['author' => 'Alice', 'tag' => ['php', 'cms']],
);

$id = $collections->addItem($form, actorId: $currentUserId);
$collections->updateItem($id, $form, actorId: $currentUserId);
```

`$collections` is an injected `CollectionsApiInterface`. The user ID comes from the trusted
operation context. If `actorId` is not passed, the operation is considered a system operation.
Creation sets `created_by`; updating sets `updated_by` and preserves the original author.

`updateItem()` requires an existing item in this collection. A missing ID and an attempt to move
an item to another collection return an error. Updating replaces all additional values: pass the
complete set of fields; omitted values are cleared.

## Data format and errors

The name is required and limited to 255 characters. An explicit code may contain Latin letters in
either case, digits, a period, plus, hyphen, and underscore. An empty code is generated from the
name as a slug and receives a numeric suffix if it already exists. A code is unique within a
collection and section, including items without a section. Section forms allow the same character
set.

Publication dates accept the formats `Y-m-d H:i:s`, `Y-m-d H:i`, `Y-m-dTH:i:s`, or
`Y-m-dTH:i`; an empty date means there is no boundary. The end date cannot be earlier than the
start date. The database stores dates as `Y-m-d H:i:s`, without formatting for the interface.

Additional values are passed as strings; multiple values are passed as lists of strings. Required
status, multiplicity, and type are validated. An invalid number does not become zero, and an
invalid date is not discarded. Boolean accepts `0`, `1`, and an empty value as false; integer is
limited to the PHP int range, relation must be a positive integer, and double must be finite.
Select fields validate their options; relation and file validation are described in the sections
for those types.

Date accepts `Y-m-d` or a canonical date with a zero time; datetime accepts the date-time formats
above. Short string fields are limited to 255 characters; the preview is limited to 65535 bytes.

`CollectionItemFormException::$errors` contains field messages for `name`, `code`, `section_id`,
`active_from`, `active_to`, `sort`, `values.<field code>`, and other validated attributes. A
separate `CollectionItemCodeAlreadyExistsException` is used when a code is already taken. The
admin form uses the same flow and displays errors next to the fields.

## Transactions and concurrency

The item and its additional values are saved in one transaction. For a larger atomic operation,
another module uses `Johncms\Database\ConnectionInterface::transaction()`: a nested save becomes a
savepoint. An action to run after this operation commits is registered with
`CollectionItemRelationsApiInterface::afterCommit()`. An exception during saving restores the
previous data; rolling back the caller's transaction also rolls back the created items. The save
flows do not run DDL.

Saves to the same collection are serialized by locking its row. The check for a taken code and the
item being changed uses a locking read, not a read from the outer transaction's old snapshot.
These guarantees apply to writes through the API or `SaveCollectionItemUseCase`; direct writes to
the repository or tables bypass this protocol.

`CollectionWriteConflictException` means that the entire outer operation must be retried because
of concurrency. A savepoint does not refresh the outer transaction's old snapshot. This can happen,
for example, when [MariaDB snapshot isolation](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-system-variables#innodb_snapshot_isolation)
is enabled. The module does not change server settings. The admin interface offers to retry the
save while preserving the entered data.

## Reading and paginated queries

The `findCollection()`, `getItem()`, and `getItemByCode()` methods return immutable DTOs, while
`getItems()` returns a plain list of `CollectionItemDTO` objects, without Eloquent models or
collections. Properties use camelCase: `collectionId`, `sectionId`, `previewText`, `createdAt`,
`createdBy`, `viewCount`. Additional field values are available in `$item->values` by code.
Unfilled and unloaded fields are absent from this map.

Item dates and Date/Datetime additional fields are returned as `DateTimeImmutable` in UTC;
historically missing dates are returned as null. HTML is returned unchanged: the consumer prepares
it for Twig through the shared content pipeline.

```php
use Johncms\Modules\Collections\Domain\Enums\FilterOperator;
use Johncms\Modules\Collections\Domain\Enums\SortDirection;
use Johncms\Modules\Collections\Domain\Query\ContentCollectionItemQuery;
use Johncms\Modules\Collections\Domain\Query\FieldFilterDTO;
use Johncms\Modules\Collections\Domain\Query\OrderByDTO;

$page = $collections->getPage(new ContentCollectionItemQuery(
    collectionId: $collectionId,
    filters: [new FieldFilterDTO('field.author', FilterOperator::Eq, 'Alice')],
    orderBy: [new OrderByDTO('item.created_at', SortDirection::Desc)],
    limit: 20,
    offset: 0,
    fields: ['author', 'tag'],
));

foreach ($page->items as $item) {
    // $item->id, $item->name, $item->values['author']
}
$total = $page->total;
```

`getPage()` returns `items`, `total`, `limit`, and `offset`. Total is not limited by limit/offset.
The default limit is 100; allowed values are 1–1000, and offset is 0–1000000. When sort values
are equal, the ID is added as a tie-breaker unless it was specified explicitly. Sorting a
multiple-value field uses its first value in sort/id order. This API does not provide unlimited,
unbounded reads.

`fields: null` loads all additional values, `fields: []` loads none, and a list of codes loads only
the selected fields. Values are loaded in batches, without a separate query for each item.

### Field paths and filters

Base columns are addressed as `item.name`, `item.id`, `item.active_from`; additional fields as
`field.name`, `field.author`. An additional field with the same code as a base field does not
change the meaning of the query. Bare codes without a prefix are not accepted. An unknown field,
sort key or selected code, a value of the wrong type, or an unsupported operator causes an
`InvalidArgumentException`.

Integer/Relation filters accept int, Double accepts int or finite float, Boolean accepts bool,
Date/Datetime accepts `DateTimeImmutable`, and text types accept string. `In` accepts a list of up
to 1000 values of one supported type. `Like` is supported for text types; ordering comparisons
are supported for numeric types and dates. `Eq` with null selects a base NULL or the absence of an
additional value; null is not supported inside `In`. Filters are joined with AND.

`includeSubsections: true` selects items in the subtree of the specified `sectionId`.
`onlyActive: true` applies the shared publication policy: the collection, item, and entire section
chain must be active, and the date window must be open. To display items to visitors, use the
separate public API, which applies this policy regardless of the passed `onlyActive` value.

## Partial updates

`updateItem()` saves the complete form. To change individual properties, use `patchItem()`. It
validates only the properties being changed, so existing values in other fields do not interfere:

```php
use Johncms\Modules\Collections\Application\DTO\CollectionItemPatchDTO;

$collections->patchItem($id, new CollectionItemPatchDTO(
    attributes: ['name' => 'New title', 'previewText' => null],
    values: ['tag' => ['php', 'news'], 'author' => null],
), actorId: $currentUserId);
```

Omitted base properties and additional fields are preserved. `attributes` keys match the form
properties: `name`, `code`, `sectionId`, `active`, `activeFrom`, `activeTo`, `sort`,
`previewText`, `detailText`. Null is allowed for sectionId, texts, and dates; the name cannot be
cleared.

Additional values are passed as strings, and multiple values as lists of strings, as in the
complete form. A passed list replaces all values for that field. Null removes the value, including
an optional Boolean; the string `0` saves Boolean false. A required field cannot be cleared. An
omitted field is neither deleted nor recreated. Changing the collection, system dates, authors, or
views through `attributes` is not allowed.

Reading the current item, merging, and saving happen under one transaction lock. Concurrent
changes to different properties do not overwrite each other.

## Views

Reading through the API does not change counters. For a public view, call
`$collections->incrementViews($id)` separately: the increment is atomic and does not change
`updated_at`, the author, editor, or content. Missing, disabled, and out-of-window items are
rejected, as are items in a disabled collection or a hidden/unreachable section chain. The
collection's `public` flag does not affect whether the API can count a view.

Preview only reads data. The consuming module is responsible for repeat-view rules (for example,
one view per session).

## Historical import from an update hook

`CollectionsImportApiInterface` creates items and sections with their original dates. It is
available inside the trusted `SystemOperationContext`, which the core opens for the duration of
`Installer::update()`. A normal import call outside this context is rejected with
`LogicException`; there is no HTTP parameter to enable the context. The context is closed even if
the hook throws an exception.

Inside the hook:

```php
use Johncms\Modules\Collections\Application\Api\CollectionsImportApiInterface;
use Johncms\Modules\Collections\Application\DTO\CollectionItemHistoryDTO;

$importer = di(CollectionsImportApiInterface::class);
$id = $importer->importItem($form, new CollectionItemHistoryDTO(
    createdAt: new DateTimeImmutable('2001-02-03T04:05:06Z'),
    updatedAt: new DateTimeImmutable('2002-03-04T05:06:07Z'),
    createdBy: 7,
    updatedBy: 8,
    viewCount: 123,
));
$sectionId = $importer->importSection($sectionForm, $createdAt, $updatedAt);
```

Import creates new IDs. The calling code maps old IDs to new ones. Historical attributes are not
replaced with current values; dates are converted to UTC and checked against the DATETIME range.
Items retain their original authors, editor, and views; sections retain their creation and update
dates. Content and collection membership are still validated. Section errors are represented by
`CollectionSectionFormException`, and item errors by `CollectionItemFormException`.

Import uses the shared transaction mechanism, including the caller's outer transaction. Missing
historical dates are passed as `null` and stored as SQL NULL: the import time is not substituted.
Creation and update dates are independent.

Import operations do not run DDL. Historical attributes cannot be changed through a regular patch.

## Hierarchical section API

Inject `CollectionSectionsApiInterface`. The interface returns immutable DTOs that do not depend
on Eloquent. This is administrative reading; inactive sections are also available. Read public
items through `CollectionsPublicApiInterface`, which checks the entire section chain.

```php
use Johncms\Modules\Collections\Application\Api\CollectionSectionsApiInterface;
use Johncms\Modules\Collections\Application\DTO\CollectionSectionFormDTO;
use Johncms\Modules\Collections\Domain\Query\ContentCollectionItemQuery;

$sectionId = $sections->addSection(new CollectionSectionFormDTO(
    collectionId: $collectionId,
    parent: null,
    code: 'technology',
    name: 'Technology',
    description: 'Section description',
    active: true,
    sort: 100,
    metadata: ['seo' => ['title' => 'Technology news']],
));

$section = $sections->findSection($collectionId, $sectionId);
$path = $sections->getPath($collectionId, $sectionId);
$resolved = $sections->resolvePath($collectionId, ['technology', 'php']);
$tree = $sections->getTree($collectionId);

$page = $collections->getPage(new ContentCollectionItemQuery(
    collectionId: $collectionId,
    sectionId: $sectionId,
    includeSubsections: true,
));
```

`findSection()` returns null for a missing section or one that belongs to another collection.
`getPath()` returns the path from the root to the section itself; for a missing section or one in
another collection, it returns an empty list. `resolvePath()` takes the full chain of codes from
the root; it does not search for a match by the last code alone. It returns null if the chain
cannot be resolved; an empty chain also returns null. Invalid path segments cause an
`InvalidArgumentException`.

`getTree()` returns a flat list of `CollectionSectionTreeNodeDTO` objects in tree traversal order.
Each node contains `section`, `depth`, `items` (in that section only), and `itemsInSubtree`
(including descendants). Siblings are ordered by sort, name, and ID. Counts include hidden and
scheduled items, as in the admin interface; for public counts, use `countItems()` with the required
query. The tree and counts are loaded in one query, without a separate query for each section.

### Item selection scope

- Entire collection: `sectionId: null` (default), including items without a section.
- Only items without a section: `withoutSection: true`.
- Only the selected section: `sectionId: $id`, `includeSubsections: false`.
- Selected section and all descendants: `sectionId: $id`, `includeSubsections: true`.

Conflicting combinations are rejected: `withoutSection` together with `sectionId` or
`includeSubsections`, and `includeSubsections` without a section. An unknown subtree ID or an ID
from another collection returns an empty result. `countItems()`, `getItems()`, and `getPage()` use
the same scope; the section filter in the admin interface includes the same subtree.

### Saving, moving, and metadata

`addSection()` returns an ID. `updateSection($id, $form)` replaces the entire form, including the
description and metadata. To move a section, pass the new `parent`; to move it to the root, pass
null. The parent must exist in the same collection. Moving a section under itself or a descendant,
or between collections, is rejected; updating a missing ID does not create a new section.

Codes are unique among siblings. Validation and saving run in one transaction under a collection
lock: concurrent moves cannot create a cycle, and concurrent creation of root sections cannot
create duplicate codes. Field errors are returned in `CollectionSectionFormException::errors`, a
duplicate code causes `CollectionSectionCodeAlreadyExistsException`, and a transaction conflict
causes `CollectionWriteConflictException`. An outer transaction can roll back the save.

`metadata` is an associative array with named keys and JSON-compatible values; an empty array
clears the settings. PHP objects and resources are not accepted. The serialized size is limited
to 1 MiB (the column is LONGTEXT), and the depth to 32 levels. The description is saved without
HTML escaping: use Twig to output text and the standard content renderer to output HTML.

The section form provides a parent selector and a JSON object field for metadata. The section and
its descendants are excluded from the parent list; a forged POST is validated by the same use case
as the API. Historical `importSection()` also uses this save flow and preserves the original dates.
The `add_metadata_to_collection_sections` migration adds metadata storage; apply it on an existing
site through the standard system update.

`deleteSection()` requires an explicit `SectionDeletionMode`: delete the items in the subtree or
move them to a retained section in the same collection. Details and confirmation are described
below.

## Publication and public reading

For visitor-facing output, inject `CollectionsPublicApiInterface`. It provides
`getItems()`, `countItems()`, `getPage()`, `findItem($collectionId, $id)`,
`findItemByCode($collectionId, $sectionId, $code)`, and `incrementViews($id)`.
Result types and selection parameters match those of the administrative
`CollectionsApiInterface`. The administrative `getItem()`/`getItemByCode()` methods also read
hidden items and are intended for management. The public API always applies the publication
policy, even when `onlyActive: false`.

An item is available when all of the following are true:

- the collection is active;
- the item is active;
- `active_from` is absent or no later than the time of reading;
- `active_to` is absent or no earlier than the time of reading;
- the section and all its ancestors are active, and the chain reaches the root of this collection.

Items without a section are checked without a chain. Cycles and unreachable sections are blocked
from public reading. The same rules apply to custom pages, the sitemap, and the view counter. The
collection's `public` setting allows its own URLs and inclusion in the sitemap; false does not
prevent the owning module from displaying active collection content through the public PHP API.

### Publication date and read time

`CollectionItemDTO::publishedAt` is `activeFrom ?? createdAt`; it is a `DateTimeImmutable` in UTC
(or null if both source dates are missing). The virtual column `item.published_at` is available
for filtering and sorting with the same semantics. The creation date does not limit availability:
the schedule is controlled only by `active_from`/`active_to`.

By default, the public API and custom public lists sort by publication date descending, then by ID
descending. An explicit `orderBy` is preserved, with ID as a stable tie-breaker. The default
administrative sort remains sort/id.

The query fixes `at` when it is created. A single `getPage()` uses that time for both the list and
total; a custom public page also passes one time to count/list, and the sitemap uses one time for
all queries. When needed, a PHP consumer passes an explicit `at: new DateTimeImmutable(...)` to
`ContentCollectionItemQuery`. The value is converted to UTC; date comparisons have one-second
precision, and both boundaries are inclusive. Cards and view increments use the current time.
Reading content does not itself increase views: the consumer handles repeat-view rules and calls
`incrementViews()` separately.

### Protected preview

The admin item list has a “Preview” action, also available for hidden content and private or
disabled collections. Its address is:
`/admin/collections/{collectionId}/items/{id}/preview`.
The preview stays in the admin interface, uses the same text and additional-value output as a
public card, and returns `Cache-Control: private, no-store` and
`X-Robots-Tag: noindex, nofollow`. It does not change publication, the edit date, or views.

For a custom template, inject `CollectionsPreviewApiInterface` and call
`findItem($collectionId, $id)`. Through `AccessCheckerInterface`, the API checks that the current
authenticated identity has the `collections.manage` permission, including on a direct PHP call.
It is not possible to pass a user ID or a flag to bypass the check. On denial, it throws
`CollectionPreviewAccessDeniedException`; a missing item or one from another collection returns
null. The HTTP route is also protected by admin middleware. A public URL parameter does not enable
preview or change the publication rules.

## Predictable deletion

Deletion is permanent. An item and its additional values are deleted through
`DeleteCollectionItemUseCase`, regardless of database foreign-key cascade support. The same
operation is called for every item when a section or collection is deleted; C6 handlers delete
related owner data in the same transaction, and shared files are handled after the outer commit,
after checking for remaining references. A missing item or one from another collection is rejected
with `CollectionItemFormException`.

### Deleting a section

```php
use Johncms\Modules\Collections\Domain\Enums\SectionDeletionMode;

$preview = $sections->previewDeletion($collectionId, $sectionId);
// Show $preview->name, $preview->sections - 1 (subsections) and $preview->items.
$sections->deleteSection(
    $collectionId,
    $sectionId,
    SectionDeletionMode::MoveItems,
    targetId: $destinationSectionId,
    expectedRevision: $preview->revision,
);
```

`CollectionDeletionPreviewDTO` contains `collectionId`, `sectionId`, `name`, `sections`,
`items`, `fields`, and `revision`. For a section, `sections` includes the selected section, and
`items` counts all items in its subtree, including hidden, scheduled, and expired items; `fields`
is 0.

The mode is required:

- `SectionDeletionMode::DeleteItems` deletes items and their values, then deletes sections from
  the leaves up to the root. Do not pass `targetId` in this mode.
- `SectionDeletionMode::MoveItems` moves all items in the subtree directly to `targetId`, then
  deletes the old sections. The original section nesting is not preserved.

The destination section must exist in the same collection and be outside the subtree being
deleted. The root (no section) is not a valid destination. Codes, authorship, views, creation
date, activity, publication window, and field values are preserved; the edit date is updated when
items are moved. Availability after the move is determined by the destination section's chain.

Item codes must remain unique in the new section. Conflicts with existing destination items or
between items from different source subsections roll back the whole operation, including moves
already made. Codes are not renamed automatically: choose another section or fix the codes before
moving. The check uses the database's own code comparison rules.

### Deleting a collection

```php
$preview = $collections->previewCollectionDeletion($collectionId);
// Show $preview->items, $preview->sections and $preview->fields.
$collections->deleteCollection($collectionId, expectedRevision: $preview->revision);
```

All items (including root items), their values, sections, and field definitions are deleted, then
the collection itself. The map of its own public URLs is invalidated. Content in other collections
is not affected; invalid section/item references from another collection block deletion.

### Confirmation and transactions

The admin interface shows one dialog for both a regular page and a modal window. No mode is
preselected for a section; the action must be chosen explicitly. The destination list excludes
the section being deleted and its descendants. POST must include `revision`; deletion does not run
if the mode, destination for a move, or confirmation is missing.

`revision` records the composition and placement of affected items and sections, their codes, and
edit dates; for a collection it also includes field definitions. If this state changes, the action
is rejected, and the dialog shows fresh counts and asks for confirmation again. This checks that
the data is current; it does not replace access checks or CSRF protection. A PHP consumer can pass
`expectedRevision` to tie the action to the preview; if this argument is omitted, the operation
covers the current contents under a lock.

The plan is rebuilt inside the transaction using current locking reads and a shared collection
lock. A concurrent save cannot leave an item at the root after section deletion. An outer
transaction can roll back the entire cleanup or move. Selection errors, code conflicts, and stale
confirmation are reported in `CollectionDeletionException::errors`; a transaction conflict is
reported as `CollectionWriteConflictException`, after which the entire outer operation must be
retried. Direct row deletions through the repository do not provide these guarantees.

## Change handlers and cache

Implement `CollectionChangeHandlerInterface` and register the service in the module's DI:

```php
$services->set(MyCollectionHandler::class)
    ->autowire()
    ->tag('johncms.collections.change_handler');
```

Both methods receive an immutable `CollectionChangeDTO`: `entity` (`item`, `section`,
`collection`, `field`), `action` (`saved`, `moved`, `deleted`), `collectionId`, `id`,
`before`, `after`, `imported`. The `CollectionChangeStateDTO` state contains `containerId`
(the item's section or the section's parent), `active` and `code`. For creation, `before` is null;
for deletion, `after` is null. `active` does not apply to fields and is null.
When the section or parent changes, the action is `moved`; for other saves it is `saved`.
The view counter is a separate read/count operation, with no content change handlers.

`withinTransaction()` runs synchronously in the change transaction. It deletes related comments,
votes and other required owner rows using the shared database connection. An exception rolls back
the original change and related rows. The item deletion handler runs before its values are cleared;
deleting a section or an entire collection follows the same path for each affected item.
Collections do not delete another module's tables themselves.

`afterCommit()` runs only after the outermost transaction commits, including ORM savepoints and
operations inside `ConnectionInterface::transaction()`. A rollback cancels the derived phase.
This is where the search index is updated, the cache is cleared and physical files are deleted.
The state data records the specific change; when building derived views, the handler can read the
final state again through the API.

Failure in one derived handler does not undo the completed change or prevent other callbacks from
running. Exceptions are collected in `Johncms\Database\AfterCommitException::failures`.
The HTTP response clearly warns that the operation has already completed and must not be repeated.
Fix the cause and rebuild the derived data; details are in the log. A CLI/PHP consumer must
distinguish this failure from a failure before commit.

A historical import passes `imported: true`: required handlers run, while the derived phase is
skipped. The importing hook rebuilds the index and cache once after the transfer. Do not open an
outer transaction with direct `PDO::beginTransaction()` for collection operations: its final
commit cannot be observed. Use `ConnectionInterface` or the ORM.

### Unavailable owner

`collections.owner_module` stores the owner module key (for example, `johncms/news`); null means
an independent collection. If the module is not loaded, its handlers cannot remove dependent
data: deleting an item, subtree or collection is rejected before cleanup, with a message that the
owner must be enabled. Reading and editing remain available. The owner field cannot be edited in
the regular collection form; module declarations use it in the next stage.
The `add_owner_module_to_collections` migration is required.

### Targeted invalidation

Tag derived collection data with `CollectionCacheInvalidator::tag($collectionId)`
(`collections_<id>`). The standard handler clears this tag after changes to items, sections, the
schema or the collection itself. Tags for other collections remain valid. The map of owner URLs
has a separate tag, invalidated when the collection changes; reading it inside a transaction
bypasses the persistent cache, so a rollback does not leave an uncommitted map behind.

Published items, counts and availability chains are not currently cached. Their time windows are
checked by an SQL query at the time of the operation, so publication starting or ending requires
no write event and is not delayed by a cache. This applies to public APIs, owner pages and sitemap
generation.


## Module declarations

A module registers `CollectionDeclarationProviderInterface` with the
`johncms.collections.declaration_provider` tag. `owner()` returns the key of the installed
module; `collections()` returns `CollectionDeclarationDTO` declarations. The `(owner, key)` pair
is stable: get the collection through `findDeclaredCollection()` and do not store its numeric ID
in code. Labels are defined with `CollectionLabelDTO::translatableLabel('news', 'News')`: the
original msgid and domain are stored in the database, and the translation is selected when read.
The method is recognized by the translation scanner.

The synchronizer runs before update handlers during installation, enablement and `system:update`.
It creates the collection and fields, adds default settings while preserving the administrator's
choices, and renames a field through `renamedFrom` without changing its ID or values. User fields
are not assigned to the owner; a code conflict requires an explicit rename by the administrator.
Regular forms cannot change or delete declared fields.

Changing the type or multiplicity of a populated field requires a trusted update handler: use
`CollectionSchemaApiInterface` to prepare a compatible structure, migrate the values, then delete
the old field. `saveOwnedField()` can create a temporary owner field; `saveField()` returns the ID.
Wrap the structure change and migration in a shared transaction. After the handlers run, final
validation requires the declaration to match. The synchronizer does not remove extra fields or
convert data automatically. The `collections.declarations` system check reports remaining
differences.

For links, implement `CollectionOwnerUrlProviderInterface` with the
`johncms.collections.owner_urls` tag: URLs for the site workspace, item, section, preview and
settings. `itemUrls()` returns URLs for a whole list and must not read sections for each item; use
the sections API's `getPaths()`. Root-relative and HTTP(S) addresses are allowed. If the owner is
missing or disabled, links remain empty. An owner collection does not get duplicate pages through
the shared router or collection sitemap.

The `add_declaration_metadata` migration is required. The declaration's content permission is
stored in the `_content_permission` setting and checked for user operations.


## Content permissions

`collections.manage` manages the schema and grants full access to all collections. An editor only
needs the `_content_permission` permission for the specific collection: a module declaration
sets it in code, while for an independent collection the administrator selects it in settings.
The default is `collections.manage`. The form cannot override owner settings.

Item, section and preview routes check permission for the specific collection on the server.
An editor cannot access the list of all collections, fields, schema settings or collection
deletion. Tabs are hidden; owned collections are available through direct links in the menu.
The owner module can point its menu item directly to
`CollectionWorkspaceMapper::url($collectionId)`; its alias remains active in the workspace.
The owner URL contract adds a settings tab.

For operations on behalf of a visitor, inject `CollectionsUserApiInterface`: reading, creating,
editing and deleting items and sections are limited to the permitted collection. The author ID
comes from `CurrentUser`; another item's ID cannot be used to move it into an accessible
collection. A denial throws `CollectionAccessDeniedException`; the consumer's HTTP controller
maps it to 403. `CollectionsPreviewApiInterface` applies the same policy.

`CollectionsApiInterface` and the sections and schema APIs remain trusted PHP APIs for internal
module services. They are not HTTP APIs and do not replace the user guard. Historical import also
requires an active `SystemOperationContext`; synchronization runs only as part of the standard
update process. Public reads use `CollectionsPublicApiInterface`.


## Images in text and file lifetime

The administrative preview and text editors upload images through the shared
`StoreEditorImageUseCase` and `FileStore`; the standard size, format and resizing limits apply.
The `POST /admin/collections/{id}/uploads?context={token}` endpoint checks the content permission.
The context is created by the form or by `POST .../uploads/context` (`item_id` for editing) and is
bound to the collection, editor and, when editing, the specific item. Substituting another file
ID or context does not grant permission to assign the upload.

`CollectionItemFormDTO::uploadContext` passes the context on save; the partial API accepts
`uploadContext` in attributes. Saving the item and transferring its temporary references happen
in one transaction. A validation error preserves the context for resubmission. A successful
submission consumes it; the context cannot be reused. The client API does not assign
`attached_files[]` from the request on its own: the server-side context registry is the source.

The context accepts new uploads for 24 hours. The form lives longer: saving also works with an
expired context and takes its files, while showing the form again extends the context. A context
already removed by cleanup contains no files, and saving proceeds without them. The
`collections:cleanup-uploads` command runs hourly through the scheduler; `--ttl-hours` and
`--batch-size` (1..10000) are available. It removes cancelled uploads after the expiration period
and preserves fresh contexts. Images remain registered to the item until it is deleted, even if
the author removes the image from the text.

Deleting an item clears references inside the transaction. The bytes and `files` row are deleted
after the outer commit only when neither an item nor a temporary context refers to the file. An
item whose preview, text or text field contains the file URL also holds it: before deletion, that
item becomes a file holder. This check does not inspect the text of other modules. A rollback
preserves the files. Separate `files` rows with the same path also protect shared bytes.

A trusted import calls `CollectionFileReferencesApiInterface::registerExisting()` inside
`SystemOperationContext`: it registers references to existing IDs from `FileStore` without
copying. A rollback of the shared transaction rolls back the references. By default,
responsibility for physical deletion remains with the external owner; `transferOwnership: true`
transfers it to collections. Use this flag only when transferring exclusive responsibility for
the file: references from other modules to the same ID are not included in the collections
registry.

The `create_collection_file_links` migration is required: contexts, the responsibility registry
and references.


## HTML and metadata

The item API returns the original `previewText`, `detailText` and HTML field values, without
sanitizing them on save. Before output, use `GetPublicItemUseCase::format()` or
`ItemContentFormatter`: the preview, text and HTML fields pass through the shared
`ContentRendererInterface`, including sanitization, media and CMS converters. An empty result is
null. The prepared view uses `Twig\Markup`; regular string fields remain strings and are escaped
by Twig. Do not apply `raw` to original API DTOs. Multiple HTML values are output separately so
joining strings does not lose the safe markup type.

HTML fields use the shared admin editor with C9 uploads. For multiple HTML values, each value is
passed in a separate `field_code[]`, including multiline HTML. An empty additional editor adds a
value; saving opens the next one, and clearing removes the value.

SEO fields have the roles `meta_title`, `meta_description`, `meta_keywords`; the field code is
arbitrary. The role is set in the schema or declaration and is unique within the collection.
These fields are not duplicated in the regular values block. `PublicItemDetailDTO` contains the
prepared `metaTitle`, `metaDescription`, `metaKeywords`. All three pass through
`ContentRendererInterface::toPlainText()`. By default, the description comes from the preview,
then the text; an empty sanitized string does not prevent fallback. Owner collection pages use
these values for meta tags.

Sections store the same keys in `metadata`: the generic form provides separate fields and
preserves other user JSON keys. A section's title, description and keywords apply to its list,
with the usual pagination suffix. Original HTML metadata values are converted to plain text on
output.


## Search and tags

`ContentCollectionItemQuery::search` accepts `CollectionTextSearchDTO($term, fields: ['extra'])`.
The DTO rejects an empty term or one longer than 255 characters: first pass visitor input through
`CollectionTextSearchDTO::normalizeTerm()` and treat an empty result as no query. The name,
preview and text are always included; `fields` explicitly adds codes for string, text and HTML
fields. Unknown or unsuitable fields are rejected. The list, count and `getPage()` use the same
search; the public API enforces the C4 publication policy.

The `collection_search_documents` index contains plain text from the shared pipeline, with case
and whitespace normalized. HTML tags, removed unsafe content and media markup do not become
search terms. Search is a literal substring match, including `%`, `_` and short words; FULLTEXT
and its dependence on language and minimum length are not used yet.

`CollectionSearchIndexer` updates the index through afterCommit C6. A failure does not undo the
saved content and is visible to the caller. A rollback does not index uncommitted data. Historical
imports skip derived callbacks and call `CollectionsImportApiInterface::rebuildSearch()` once
after the transfer; the rebuild can be part of the overall import transaction. `rebuildAll()` is
called by the installation/update handler. Manual command: `collections:rebuild-search
[--collection=ID]`. Each collection is rebuilt atomically, with its row locked and IDs read in
batches.

Admin search also preserves the filter by ID and code. Collection settings let you select
additional text fields (`settings.search_fields`), without giving editors access to the schema.

Tags are a multiple `string` field with the `tags` role (the code can be anything). The common
save boundary converts values to lowercase, removes leading, trailing and repeated spaces and
duplicates, while preserving the order of first appearance. Exact `Eq` or `In` comparison also
normalizes the query; `Like` is rejected for tags. `php` and `phpstorm` are different values.

The form supports adding and removing individual tags and suggestions. Without JavaScript, a
textarea with “one value per line” remains available. `CollectionsPublicApiInterface::suggestTags()`
applies collection, item and all-section availability and the publication window; the user API
and administrative endpoint check the content permission for the specific collection and can
show draft tags to an authorized editor. Suggestions are limited by field, collection, prefix
and limit.

The `create_collection_search_documents` migration and `system:update` are required for the
initial rebuild.


## News collection

`johncms/news` declares a collection with the stable key `articles`, code `news` and content
permission `news.manage`. Retrieve it with `findDeclaredCollection('johncms/news', 'articles')`.
The module depends on collections; the module manager accounts for this dependency when disabling
and deleting modules.

`name`, publication, authors, dates, views and preview use the item's base fields;
`news_articles.text` corresponds to `detail_text`. Owner fields are `page_title` (role
`meta_title`), `description` (`meta_description`), `keywords` (`meta_keywords`) and multiple string
`tags` (role `tags`). `keywords` and `description` have type `text` so the migration does not
reduce the capacity of the old columns. Source labels are stored in the `news` domain. Section
text corresponds to the collection section's `description`, and SEO to the metadata keys;
existing files are registered through C9 during migration without copying.

The owner builds the existing URLs `/news/`, `/news/path/` and `/news/path/article.html` through
the collection tree API, adds protected preview and the `/admin/news/settings` link. The
collection does not get a second copy of its pages through a catch-all or collection sitemap.

Routes, the homepage, menu, search, sitemap and comment feed use the collections API. The “News”
menu item leads directly to the workspace; the old CRUD pages and `/admin/news` routes are removed
without redirects. `/admin/news/settings` remains for view, homepage and SEO settings.
Synchronization creates the schema, and the update hook performs the migration.


## Module relations and reading news

`CollectionLookupApiInterface::findDeclared()` is a lightweight collection lookup suitable for
lifecycle handlers: it does not depend on item services and does not create DI cycles. For
comments, votes and other related data, use
`CollectionItemRelationsApiInterface::withItemLock($collectionId, $itemId, $operation,
publishedOnly: true)`. The operation runs in a shared transaction after locking the collection
and item; C4 publication is checked with a locking read, including sections and the collection.
This matters inside an outer transaction with an old snapshot. Checking the current visitor's
permissions remains the consumer's responsibility. A missing, foreign or inaccessible item is
rejected. `withCollectionLock()` serializes cleanup after commit; it also runs for a collection
that has already been deleted. In this transaction, `CollectionFileReferencesApiInterface::isReferenced()`
locks the file registry and checks current references before the owner physically deletes the file.

`ContentCollectionItemQuery(includeText: false)` excludes the preview and text from the query:
the corresponding DTO properties are null, while the other base fields are preserved. Together
with `fields: []`, this allows building a sitemap and service lists without loading large texts
and EAV values.

The new news layer uses `NewsReadServiceInterface` for lists with subtrees, items, sections and
paths, C11 search, exact tags, the homepage, the new content counter, sitemap and preview.
`NewsArticleViewDTO`/`NewsSectionViewDTO` prepare safe HTML, plain-text SEO and a view for the
existing Twig templates through `toTemplate()`. Authors are loaded in batches; a missing author
is represented by null. Comment counts, rating and the current vote are also fetched in batches.
Views are recorded separately, once per session (`news_viewed_items`), excluding previews.

`NewsDiscussionServiceInterface` reads and changes discussions by `item_id`: the item must belong
to the news collection and be published. The action author is always taken from `CurrentUser`.
Publication is checked again with a locking read immediately before writing. Comments require
`news.comments.post`, votes require `news.vote` (User by default), and deleting other users'
comments and the moderation feed require `news.comments.moderate`. IP and other service details
are available only to moderators. Direct calls to the service apply the same rules as HTTP. A
repeat vote replaces the previous one; uniqueness of `(item_id, user_id)` is also protected by
the database. Foreign and unregistered attachments are rejected.

The C6 handler deletes comments and votes together with the item or subtree in one transaction.
Comment files are deleted after the outer commit, after checking remaining comments and collection
references; files in other directories are not deleted. A rollback restores the discussion and
preserves files. The moderation feed builds `#article-comments` links through the owner.

The news `add_collection_item_to_discussions` migration is required: nullable `item_id`, indexes
and vote uniqueness. Temporary `article_id` and old foreign keys are removed by the update hook
after a successful migration. The running module has no foreign keys to collection tables.


### Migrating news during update

`NewsLegacyImporter::import()` is the data phase of the news update hook. It is available only in
a trusted system context, runs under a collection lock and rolls back entirely on error,
including sections, EAV, file references and discussion `item_id` values. The service does not
delete old rows: the calling hook deletes them after verification in the same outer transaction.
There is no separate migration command; run `system:update`.

The migration transfers the tree, original unescaped text, publication, dates, authors, views,
SEO and CSV tags. Deleted sections, their descendants and articles in those branches are excluded.
`NewsLegacyImportReportDTO` contains ID maps, verified URLs, counts and warnings. Canonical article
URLs are preserved: identical codes in different sections represent distinct articles. The old
bug that searched by code alone is not reproduced. If URLs collide, the first ID keeps the code
and the others get `-legacy-<ID>`; all original codes are reserved first. Empty codes are
generated from the title. All changes are listed in the report. A conflict with an existing
collection item stops the migration without changing it. A damaged tree, attachment JSON or
dates also require explicit data repair. MySQL zero dates are replaced with NULL with a warning;
missing file registry entries are reported, while other files are registered without copying.

Cleanup candidates for files of excluded articles are saved transactionally in
`news_legacy_cleanup_files`, so a failure after commit does not lose the queue. After commit, the
hook deletes orphaned discussions, processes the file queue and removes old tables and
`article_id`. Shared article and comment files are kept until their last reference is removed.
The internal `CollectionFileReferencesApiInterface::transferOwnership($fileId, $toCollections)`
transfers responsibility for physical cleanup under the caller's relationship lock: when an
external reference is added, its owner takes responsibility; after the last external reference
is removed, responsibility passes to collections if they still have references.
`registeredFileIds()` lets a trusted integrator verify references for a specific item. These
methods do not give visitors permission to read or assign a file.


The `NewsStorageUpdater` hook first removes old foreign keys outside the data transaction. The
import, verification, writing of `item_id` and deletion of old rows run in one transaction without
DDL. On failure, all data is rolled back; a retry builds the ID maps again. If the rows have
already been deleted, a retry performs only the remaining cleanup. The file queue is acknowledged
one ID at a time, and search is rebuilt before the old schema is finally removed. A cleanup
failure stops the update; partially completed MySQL DDL is not rolled back, so a backup of the
database and uploads is required before updating. The report appears in `system:update` output
(including the administrative task log) and the general application log.

Until the update is complete, public routes return 503 with `Retry-After`, and the workspace,
uploads and news changes through the PHP API are disabled. Additional owner restrictions are
implemented by `CollectionContentAccessProviderInterface` (tag
`johncms.collections.content_access`); they also apply to schema management. The C6 handler also
protects direct trusted write operations outside the system context. Trusted hook permission
cannot be activated by HTTP input. Voting, adding and deleting comments, and uploads use POST
with CSRF; public reads keep the existing GET URLs. A full `system:update` rebuilds the sitemap
after all hooks and before marking the update complete.

## Field roles

A role gives a value a special meaning. `meta_title`, `meta_description`, and `meta_keywords` are available to string, text, and html fields and populate the page metadata; `tags` requires a multiple string field. The field form offers only roles suitable for the field type; a module role with another code is preserved and remains selected. A trusted update hook can prepare a field with a role before changing its type.

## Field input settings and defaults

`CollectionFieldFormDTO.settings` stores `hint` (up to 2000 characters), `default`, `min_length`,
`max_length`, `min_value`, `max_value`, and `max_values`. These parameters are available in the field form; the hint is displayed as escaped text. For fields declared by a module, the original msgid is stored in `hint`, and the field's `label_domain` is used when displaying it. To extract the string in a declaration, use `CollectionLabelDTO::translatableLabel('news', 'English hint')->message`. Custom fields without a domain display the hint literally. Length is measured in Unicode characters of the original value; numeric bounds are inclusive. Integer bounds must be integers, and comparisons preserve 64-bit integer precision. Double values must be finite. String storage is still limited to 255 characters; the number of values is limited to 1–1000 (1000 by default). Invalid constraints and defaults are rejected when saving the schema, including in declarations. Additional extension settings are preserved; the entire object must contain JSON-compatible values, with a depth of up to 32 and a size of up to 65535 bytes.

The default is passed as a string, or as a list of strings for a multiple field, matching the PHP API input. For example: integer: `'12'`, date: `'2001-02-03'`, boolean: `'0'`/`'1'`, multiple boolean: `['1', '0']`. It is applied before general validation only when creating a record without the field key. An explicitly empty string or empty list suppresses the default. Updates and patches do not apply it again; historical imports also preserve missing values. Dates and Boolean values are returned by the API using the usual DTO types. Empty strings in multiple Boolean values are skipped; an explicit `'0'` preserves false and its position.

A regular form or `CollectionSchemaApiInterface::saveField()` does not change a field's type or multiplicity while values exist: the check uses a current locking read under a collection lock. An empty field can be changed. Explicit conversion remains the responsibility of a trusted system hook: the schema change and conversion of all values must run in one outer transaction. A trusted context does not convert EAV automatically.

Multiple values in a form are passed through separate controls: multiline Text/HTML values are not split by line breaks, and Boolean false is preserved as a separate value.

### Adding and ordering multiple values

The record form and the defaults list offer “Add value”, “Remove value”, “Move up”, and “Move down”. Each value's control is submitted as a separate array item; DOM order matches EAV order. Line breaks in Text/HTML and Boolean false are preserved. Tags continue to use their own input with normalization and suggestions.

Adding, removing, and reordering rows work only with JavaScript; row buttons do not submit the form. “Save” applies the data and runs general validation. On error, the exact entered strings, including empty controls, are preserved, and the message is shown next to the group.

JavaScript performs the same operations on the page and preserves regular form submission. New HTML controls get independent administrative editors, and removed instances are disposed of along with their form handlers. While an editor or image is loading, removing the corresponding value and submitting the form are blocked with a message. IDs and labels remain unique after adding, removing, and reordering.

### Select: stable codes and option availability

`settings.options` accepts an ordered list of up to 500 objects:
`['code' => 'small', 'label' => 'Small', 'active' => true]`. A code can contain up to 255 Latin letters, digits, periods, plus signs, hyphens, or underscores; codes are unique regardless of case. A label can contain up to 255 characters. `active` is a boolean and defaults to true. The overall settings limit of 65535 bytes also applies. The field form allows adding, removing, and reordering options. These buttons, defaults, and relation selection work only with JavaScript; without it, the field form can still be submitted and validated on the server. When redisplayed after an error, the association between codes, labels, and availability is preserved.

The API returns codes. Administrative lists and general public output show labels with normal escaping; changing a label does not rewrite EAV. A single selection uses a select control; multiple selections use repeatable select controls. Duplicate selected codes are stored once, in order of first appearance. A default must refer to an available option.

An inactive option can remain only on a record where it is already stored; once removed, it cannot be assigned again. This is checked by general validation for forms, add/update, and patch, against the record's current values. A trusted historical import can register a declared inactive option. An unknown old code is shown as the previous option and preserved when editing its record, but cannot be assigned to new records.

A used code cannot be removed or changed, including its case; it can be deactivated. Unused options can be removed. Declaration synchronization preserves used options until the owner explicitly converts them; final validation reports that a hook is needed. Replacing options and rewriting all affected values are performed by a trusted hook in one outer transaction. Regular schema operations cannot bypass this restriction.

Saving and patch use current locking field definitions and apply those same definitions again when writing EAV. A stale transaction cannot select an option that has since been deactivated using an old snapshot; a concurrent conflict requires retrying the entire operation.

Record and schema forms mark the beginning and end of the complete set of controls. If PHP truncates a large automatically submitted form, saving and preview actions are rejected: a partial set cannot replace records or options. Reduce the form or configure `max_input_vars` on the server. Direct PHP APIs and older explicit POST clients without these markers retain their full/partial write contracts.

### Relation: target collection and reference integrity

A `Relation` field specifies `settings.target_collection_id`, a positive integer ID of an existing collection. This setting is also available in the field form. The API accepts record IDs as strings, or a list of strings for a multiple field, and returns integers. General add/update/patch checks that each target exists and belongs to the specified collection. This also applies to defaults and historical imports. Targets are read with locks in ascending ID order.

By default, deletion is prohibited if other retained records reference the record. Clear those relations first. The check runs in one transaction before deletion handlers and uses a current locking read, including field definitions: an old snapshot cannot hide a newly created relation. On a concurrent conflict, retry the whole transaction. References within an atomically deleted branch/collection, including cycles, do not prevent deletion; an external reference rolls back the entire operation. A record can reference itself.

To delete a whole collection, first remove or reconfigure relation fields in other collections, even if they are empty. This preserves schema integrity. Fields in the collection being deleted are removed with it. Changing the target of a populated field requires explicit conversion in a trusted hook within one transaction; the regular form/API does not allow it. Declaration synchronization preserves the previous target of a populated field until that conversion.

The record form selects targets using the same search with suggestions as the default value in the field form (`components/relation-picker.twig`, `src/admin/js/relation-picker.ts`): a single relation shows the name in the search field; a multiple relation shows an ordered list with removal, up to `max_values`. Selected IDs are submitted in hidden fields named `field_<code>` or `field_<code>[]`. Name search returns up to 30 results; selected records remain available regardless of the current results page. Names are escaped, and special search characters are treated literally. Search uses current record names without waiting for the index to be rebuilt. Search works only with JavaScript. If the user cannot access the target collection, the search field is disabled and explains why.

`GET /admin/collections/{id}/relations/{code}?q=...` returns `options` with `code` (the ID string) and `label` (the name). The user needs permission to populate both the source and target collections; permission to view public content does not grant access to private or unpublished targets. The response contains only IDs and names. A denial does not reveal names in the form, including for an already selected inaccessible target.

`CollectionsUserApiInterface` and the administrative form check the current visitor's permission for the target collection before new assignments, including defaults. An existing value is not checked again: an editor of the source collection can save a record without opening the target. Explicitly clearing a value and patching other fields also do not require permission for the previous target. Field definitions are read under the current source collection lock in the same transaction as the write; the schema cannot change between the permission check and assignment. `CollectionsApiInterface` remains a trusted PHP API for modules: it checks structure, but not HTTP visitor permissions.

#### Deletion policy and impact confirmation

`settings.on_delete` accepts `restrict` (the default) or `clear`. Required fields allow only `restrict`; even an old incompatible definition is never cleared silently. `clear` removes only values that reference the target being deleted. Other values in a multiple field and their order are preserved. The policy is available in the schema form.

Changed source records receive the system editor (`updated_by = null`), the current `updated_at`, and the usual C6 `item/saved` event. Required handlers run in the same transaction; an error in any of them rolls back both the clearing and target deletion. Derived work runs after the outer commit. If the module that owns a related record is missing, the operation is blocked: its required handlers cannot be skipped.

Defaults always prevent target deletion: first change the default in the schema, even when `clear` is enabled. Otherwise, new records would use a nonexistent ID. Deleting a collection does not consider defaults of its own fields being deleted. External fields targeting the collection still need to be removed or reconfigured.

Confirmation shows counts of values to be cleared and values blocking deletion, fields with defaults, and external schema fields, without names or contents of related records. Moving records preserves relations. The confirmation revision for deleting a branch/collection includes current incoming relations and their definitions. A new relation, policy change, or change to a related record requires confirmation again. Internal relations within the group being atomically deleted are excluded from the impact.

`CollectionsApiInterface::previewItemDeletion(id)` and the user API variant `previewItemDeletion(collectionId, id)` return a `CollectionRelationImpactDTO` with the counters `clearValues`, `blockedValues`, `defaultFields`, `schemaFields`, and `revision`. `deleteItem()` can receive `expectedRelations` to check this revision. The trusted PHP API can delete without a preview. HTTP passes `relation_revision`; clearing other records' values without fresh confirmation is rejected. Regular deletion without side-effect clears remains compatible with older explicit POST clients. Concurrent lock conflicts require retrying the entire outer transaction.

### File: registered values and separate links

A File value is always an ID in the `files` registry. EAV stores positive IDs as strings; a multiple field accepts a list of strings and preserves its order. Allowed files are those already saved in this collection's content or files in the current active editor upload context. A random registry ID, a file from another collection, or an unsuitable context does not grant permission to assign it. Validation and link creation run in the write transaction with locks on the collection and assets.

A file field has no default value: `default` is rejected when saving the schema. A template displays a placeholder such as “No photo”.

The `collection_file_value_links` table stores separate links for record values. Shared text attachments from C9 remain in `collection_file_links`. Clearing a field does not remove a standalone link from text or another field. The shared `hasLinks()` method and owner integration account for both link types.

Replacing values, deleting a record, and deleting a field release only their corresponding links. Physical cleanup runs after the outer commit, when no links remain, and only for assets owned by collections. A rollback restores EAV and links while preserving the bytes. External files do not automatically become collection-owned. A historical import in a trusted system context can register existing IDs with external ownership; transferring ownership is still done explicitly through C9.

#### File field uploads and limits

The field accepts `max_file_bytes` (an integer from 1 to 1073741824, 10485760 by default) and `allowed_mime_types` (a non-empty list of supported MIME types; all supported types by default). The schema form displays the size in the largest unit that represents it exactly, and formats grouped by type. Images and documents are selected for a new field; `null` in the settings still means all formats. Supported types are JPEG, PNG, GIF, WebP, PDF, TXT, RTF, DOC, DOCX, ODT, CSV, XLS, XLSX, ODS, PPT, PPTX, ODP, ZIP, RAR, 7Z, MP3, OGG, WAV, M4A, MP4, WebM, and MOV: their MIME types are keys in `CollectionFilePolicy::TYPES`; other format names are mapped to these.

The format is determined from the file contents. The name is considered only when the contents are insufficient: an archive might be DOCX, XLSX, PPTX, ODT, ODS, or ODP; an OLE container might be DOC, XLS, or PPT; text might be CSV. The extension from the submitted name is retained only if it matches the format; otherwise the format's extension is used, so `evil.php` containing text becomes `evil.txt`. Text can retain `md` and `log`; JPEG can retain `jpeg`. Files with macros (`docm`, `xlsm`) and SVG are not supported. Server HTTP limits and global image processing limits still apply.

`POST /admin/collections/{id}/uploads?field={code}&context={token}` accepts multipart `upload` with CSRF. The context must belong to the current editor and this collection; the field must exist and have type File. Size is taken from the temporary file, and MIME is determined from its contents; the name, MIME, and size sent by the browser do not bypass validation. The storage path extension is selected from the verified type. Images go through the general handler while preserving the original format of the field, regardless of the editor's re-encoding setting.

After processing, the saved file's size/type and the field's current settings are checked again under a collection lock. Deleting the field, changing its code/type, violating new restrictions, or using another user's or an expired context cancels upload registration and compensates for the new bytes. The success JSON preserves the C9 contract: `id`, `name`, `url`, `uploaded = 1`; field errors return 422. A request without `field` remains an editor image upload.

File field context links are marked with `field_id` and are not copied to shared text attachments when saving. Selected files are held by value links; unselected files are deleted after the outer commit. On form errors or rollback, the context and files are preserved; the usual C9 cleanup period applies. Standalone text attachments continue to hold their files.

General checks for saving, patching, and schema changes validate file availability, size, and MIME in storage. Narrowing restrictions so that saved values become invalid is rejected until explicit conversion. An old NULL registry size is read from disk without changing the original record. An unavailable file produces an error asking for recovery or re-upload.

#### Selection, preview, and form behavior

A file field value uses a hidden select. The panel displays a drop zone and file card in its place: files upload immediately, and already uploaded files can be selected in a window with search and thumbnails. Multiple dropped files fill free rows in a multiple field and add new rows up to the limit. Name search returns up to 30 matching files from this collection and the current context's own uploads; the field's MIME/size limits apply. Selected values are preserved regardless of search results.

`GET /admin/collections/{id}/files/{code}?context=...&q=...` returns `files`, a list of `CollectionFileChoiceDTO` (`code`, `label`, `url`, `size`, `sizeLabel`, `image`, `inResults`). Reading requires permission to populate the collection; another user's context does not reveal files. Inaccessible or incompatible records are not offered. A currently invalid selection is shown clearly, with an option to replace or clear it, without revealing metadata for an unrelated ID.

The form shows a link, size, and image preview; each multiple value has its own selection, upload, and clear controls. Names are escaped, and JavaScript uses text nodes. “Clear selection” and removing a row change the draft; EAV/links are released on save. The administrative list shows file names; general public output shows links and sizes. System value DTOs preserve ID strings.

JavaScript updates search and upload in place while preserving selected files. New repeatable rows receive the current library. Uploads are bound to their control: reordering does not send the result to another row. Removing a row during upload and saving while an upload is in progress are blocked with a message. Reset cancels pending responses and restores the original selection; a late response does not change it.

Files are uploaded only by script through `POST /admin/collections/{id}/uploads`; the record form is submitted without multipart data and carries only the IDs of selected files.

When `max_file_uploads` is reached, regular submission is rejected as a whole: PHP may silently discard extra file parts, so complete receipt at the limit cannot be proven. Send fewer files at a time or use separate uploads with JavaScript. Exceeding `post_max_size` is also checked; full-form markers continue to protect against truncated fields.

Physical cleanup follows the C9/P1e.2 rules: unselected uploads are cleaned up after commit, form failures and rollbacks preserve the context, and standalone and shared links are taken into account.

### Workspace labels and actions

`CollectionFormDTO::workspace` defines user interface settings. `null` preserves previously set settings; `[]` resets them. Currently, `labels` is supported with the keys `singular`, `plural`, `new`, `create`, `edit`, and `delete`: non-empty strings up to 120 characters. They are displayed literally with escaping. In collection settings, an empty field means inherit the translated default label.

A module sets the original labels through `settings['_workspace']['labels']` in its declaration; `CollectionLabelDTO::translatableLabel('news', 'News item')->toArray()` preserves the domain and msgid, and translation happens at display time. Synchronization updates these defaults while preserving user `settings['workspace']`. News uses the labels “News item”, “News”, and “Add news”.

The record form offers “Save and continue editing”, preview, and a link to the site. Links use the existing owner and publication checks; they show the saved version. Creating, editing, and cancelling preserve the filters and page of the original list through `back`. Only a URL for this collection's list is accepted; external addresses and control characters are rejected. A truncated settings form is not saved.

### Groups, order, and hidden form blocks

`workspace.layout.fields` is a map of existing field codes. Each entry can have `group` (a group name up to 120 characters) and `sort` (an integer from −1000000 to 1000000). Empty settings fields inherit the owner's defaults, then the original schema order. Groups follow the first field in the sorted list; fields without a group are combined under “Collection fields”. Settings do not change `sort`, roles, or the protection of the field definitions themselves. Fields added later remain visible.

An owner can declare `settings['_workspace']['layout']` with the same structure; a group name can use `CollectionLabelDTO::translatableLabel(...)->toArray()`. User-defined names are literal. By default, News displays tags in the “Content” group and metadata in “SEO”.

`workspace.layout.hidden_blocks` is a list of `code`, `preview_text`, `detail_text`, `publication` (active status and dates), and `place` (section and sort order). The name cannot be hidden. When editing, the server preserves the original values of hidden blocks and ignores them in POST; new records use the usual defaults. This is a user interface setting: the programmatic API can still change these fields. Settings are available without JavaScript. Unknown fields/blocks and invalid types are rejected before writing.

### List columns, filters, and sorting

`workspace.listing` and the owner's `_workspace.listing` defaults support:

- `columns`: an ordered list of `id`, `author`, `created_at`, `updated_at`, `views`, `section`.
  Additional fields with `in_list` continue to be displayed separately; authors are loaded in a batch.
- `filters`: a list of available additional filters: `author`, `created_at`, `views`.
  Search, status, and hierarchical section remain basic filters.
- `sort`: `{field, direction}`. Only `sort`, `id`, `name`, `created_at`, `updated_at`,
  `view_count`, and `active_from` are allowed; direction is `asc` or `desc`. ID ensures stable order
  when the selected value is the same. Arbitrary SQL fields/expressions and EAV sorting are not accepted.

The list GET request understands `order`, `direction`, `author` (a positive ID), `created_from`, `created_to` (inclusive ISO calendar dates), and `min_views` (a non-negative integer). Disabled filters are ignored; invalid sorting is replaced with the collection settings. Filters and selected sorting are preserved in search, filter links, pagination, and the return from the editor.

Enabled additional filters appear in the filter panel next to section and status: “Created by” — collection authors by record count (up to 100, with name search when there are more than eight); “Created” — “Today”, “Last 7 days”, “Last 30 days”, “This year”, and a custom period; “Views” — thresholds of 10, 100, 1000, and a custom value. Periods are calculated from the site's current date. A custom value is entered in the filter menu and applied with a button: the menu is inside the live list form, so it is not a separate form, and the script builds the URL. Applied filter chips show the author's name and the dates for a period.

By default, the previous order `sort ASC, id ASC` and the section and updated columns are preserved. News sets author, creation date, views, and section, enables all additional filters, and uses `id DESC`.

### Fine-grained content permissions

`CollectionFormDTO::actionPermissions` defines a map of `create`, `edit`, `publish`, `delete`,
`sections` to permission keys. `null` preserves the setting; `[]` restores inheritance. The setting is stored in `settings.content_actions` and is available in the collection form. Each action requires both base C8 access and the selected permission scoped to the collection ID. Unset actions inherit the base permission, so existing editors retain their previous capabilities. `collections.manage` still grants full access. The owner's declaration does not override this user policy.

The permissions `collections.items.create`, `.edit`, `.publish`, `.delete`, and
`collections.sections.manage` are registered without being granted to roles automatically. They can be selected in action settings or permissions from another module can be used. Assigning a fine-grained permission does not replace base access to the collection; create/edit checks also protect contexts and uploads.

Publishing permission is required to change active status, dates, and to move an active record. Changing the text of an already active record requires only `edit`. A creator without publishing permission creates inactive records. Their form has no publication controls; unchanged dates are preserved with their original seconds. The user API checks full forms and patches in the same way, under current record and collection locks. A submitted flag or partial request does not bypass permissions. The trusted module API retains its previous contract.

Sections require `sections`; activating/deactivating and moving an active section also require `publish`. Renaming and creating inactive sections do not require it. Deleting a branch with its records requires `delete`; deleting it while moving records requires `edit` and `publish`. The form and API use the same checks; unavailable actions are hidden from the list and tabs.

### Bulk actions

`CollectionBulkApiInterface` is the user API for atomic operations. `preview(collectionId,
ids, action, targetSectionId)` returns `CollectionBulkPreviewDTO`: sorted IDs and names, a revision, the target section, and relation impact. `execute(collectionId, ids, action,
revision, targetSectionId)` requires this current revision and returns the number of processed records. From 1 to 100 distinct positive integer IDs from one collection are allowed.

Actions: `publish` immediately enables records and clears both publication dates; `hide` disables them while preserving dates; `move` changes only the section (`null` means root); `delete` removes records and runs the usual cleanup of relations, files, and owner data. Publishing/hiding requires `edit` and `publish`; moving requires `edit` and also `publish` for active records; deletion requires `delete`. Permissions for every record and the usual single-record save rules are checked again.

The collection, field definitions, section tree, selected records/values, and incoming relations are read under current locks. The revision covers the action, selection, content, structure, access policy, and deletion impact. A normal increase in the view counter of a selected record does not require confirmation again. A change to the action, section, selection, or content requires reviewing the selection again. Internal cycles among records being deleted do not block the batch; external restrict/defaults block the entire batch, while optional clear values are shown for confirmation.

The batch runs in one outer transaction. A data, permission, code conflict, or required handler error rolls back previous records and related changes. There is no partial success. Derived handlers and physical cleanup remain after the outer commit under the C6 contract; their errors do not undo a transaction that has already committed.

`CollectionRelationImpactDTO::blockers` lists what holds records from deletion: the target, field, and record that references it (`source`), or the field whose default selects the target (`source = null`). `blockedTargets()` returns the IDs of held records.

In the records panel, list entries can be selected with checkboxes, including all records on the page; the selection is preserved across search, filters, and page changes, and submitted with records that are not currently visible. Actions are grouped in a panel at the bottom of the list, and confirmation opens in a modal (`POST …/items/bulk` with `X-Requested-With` returns a single dialog). If relations block deletion, the dialog names them and offers “Delete the rest”: a request with `exclude=blocked` excludes held records and displays confirmation again with a new revision. Without JavaScript, the previous form above the table and confirmation page work.

The admin panel offers checkboxes for rows on the current page, an action and target section, followed by separate confirmation. Forms use regular POST without JavaScript, use CSRF and a safe `back` to the source list. The full-form marker is placed after all external checkboxes; truncation cannot silently turn the batch into a smaller selection. On success, the exact number of processed records is shown; code conflict and changed selection errors explain why the operation was rejected. An empty, repeated, too large, or foreign selection is rejected in full.

### Live code transliteration

In record, section, and regular collection forms, the code is linked to the name by default. When the name is entered, the field is updated through server-side `Str::slug` — the same algorithm used when automatically saving a record. The chain button unlinks the fields and enables manual input; linking them again recalculates the value. The refresh button inside the field generates the code once without changing the link state. On wide screens, the chain is between the fields; on narrow screens, it is next to the code label. While a request is running, the refresh control is replaced by a small loader without changing the form height.
The protected code of an owner collection remains immutable.

Opening an existing form does not change the saved code. The selected manual mode and code are preserved after errors and auxiliary form submissions. Without JavaScript, the regular editable field remains available. Changing the name while linked changes the code and therefore the content URL; uniqueness is still checked on save.

The shared component `@admin/components/ui/slug-field.twig` sends a POST with the name and CSRF token: `/admin/collections/slug` requires structure management, and `/admin/collections/{id}/slug` requires access to that collection's content. The `{slug}` response does not save data or reserve a unique code; the result is limited to 240 characters. Requests run after a short input delay, and previous requests are cancelled; late responses do not change manual input or a reset form. Submission waits for the current result while preserving the original action button. If generation fails, the request can be retried or the fields can be unlinked for manual entry.
