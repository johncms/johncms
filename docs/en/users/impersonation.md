---
source: cf3962d9a4
---

# Impersonation

An administrator can view the site as a specific user to reproduce a report without asking for the user's password. The “Log in as this user” button appears in the admin user list for users with the `users.impersonate` permission (by default, the `admin` role).

This does not replace a cookie. The system opens a **separate session** for the user and records who opened it (`auth_sessions.impersonator_id`) and where to return (`parent_session_id`). Impersonation is therefore visible in the log and can be revoked like any other session.

## How it works

* The administrator's own session remains open and is kept in a second cookie (`jc_auth_parent`). Use the “Return to your account” button in the banner shown on every page to return.
* The session lasts **1 hour and is not extended**, unlike a regular session. If you close the tab and forget about it, the session expires after an hour. On the next request, the administrator is automatically returned to their own account.
* You cannot impersonate a user whose role is equal to or higher than yours, or yourself.
* Logging out (`/logout`) while impersonating logs you out: **both** sessions are closed.

## What the user will not see

The user is not shown the administrator's presence, and it leaves no trace in their interface:

* their `lastdate`, `sestime`, `movings` and place on the site are not updated. Otherwise, they would appear online when they are not;
* the administrator's address is not added to the user's IP history;
* these sessions are not shown on the “My devices” screen (they are visible in the admin panel).

**Known limitation:** the administrator's visit can change read markers, including forum topics, private messages and new item counters. Viewing cannot be read-only; that would prevent reproducing many reports.

## What is prohibited while impersonating

The list of permissions is set in `config/autoload/auth.local.php` (`auth.impersonation.denied_permissions`). By default, access to the admin panel, changes to settings and roles, and starting another impersonation are prohibited. These prohibitions override any role, including the user's and the administrator's.

## Log

The start and end are recorded in the [login audit](login-audit.md) as `impersonation.start` and `impersonation.stop`. **Every state-changing request** (POST and other unsafe methods) is recorded as `impersonation.action` with its method and page address.

It is technically possible to post messages as the user, and this is not prohibited: it is needed to debug some reports. The reason is that an administrator already has access to the database and can insert any message directly; impersonation does not give them new capabilities, but it does add a log.

## Settings

```php
'auth' => [
    'impersonation' => [
        'parent_cookie_name' => 'jc_auth_parent',
        'lifetime'           => 3600,
        'denied_permissions' => ['users.impersonate', 'admin.access', 'admin.settings.manage', 'admin.roles.manage'],
    ],
],
```
