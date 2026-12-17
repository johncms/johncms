---
source: de0d4dddb9
---

# Working with the current authenticated user

You often need information about the user currently on the site to decide what to show or hide.

The `Johncms\Auth\CurrentUser` service provides the current user. Request it through the constructor; use `di()` only where there is no constructor:

```php
public function __construct(
    private readonly \Johncms\Auth\CurrentUser $currentUser,
) {
}
```

The service answers questions about the visitor: `id()` returns the identifier (or `0` for a guest), `isGuest()` checks whether they are a guest, and `isValid()` checks whether they are authenticated and approved.

### Checking whether a user is authenticated

```php
if ($this->currentUser->isValid()) {
    echo 'The user is authenticated. Their login is: ' . $this->currentUser->user()->name;
} else {
    echo 'The user is not authenticated';
}
```

### User profile

Profile fields (login, settings, counters) are in the model returned by `user()`:

```php
$user = $this->currentUser->user();
```

The model is loaded with a query on first access, so a page that does not need the profile does not pay for it. For a guest, `user()` returns an empty model with default values. See [User fields and properties](fields.md) for available properties.

### Checking permissions

Permissions are no longer a number attached to a position. What a visitor can do is determined by their roles.

```php
$accessChecker = di(\Johncms\Auth\Authorization\AccessCheckerInterface::class);

if ($accessChecker->allows(\Johncms\Auth\Authorization\CorePermissions::ADMIN_ACCESS)) {
    echo 'The user can open the admin panel';
}
```

In your code, request `AccessCheckerInterface` through the constructor, not `di()`. See [Permissions](../modules/permissions.md) for details.

These are a few common examples of working with the current user. You can use other user properties in the same way, display their values, or show and hide information based on them.
