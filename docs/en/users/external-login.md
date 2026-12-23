---
source: 4919a8882e
---

# Login through external services

Users can sign in to the site through GitHub, Google, VK, and Yandex. This list is open: each provider can be disabled in the admin panel, and modules can add new ones (see the developer section below).

This is **not a separate authentication method**. The flow ends with a regular session, the same one used for password login. The user then browses the site with the usual `jc_auth` cookie, and the link to the provider is stored in the `user_identities` table.

## About VK

VK uses **VK ID** (`id.vk.com`, OAuth 2.1), not the legacy `oauth.vk.com` flow. An application registered now cannot use the legacy flow; VK will return `Security Error` without explanation. VK ID has three required features: PKCE, the `device_id` from the callback in the token request, and the profile from `/oauth2/user_info` (the address is not in the token or in `users.get`).

## Configuration

The **Registration and sign-in** tab in settings is at `/admin/settings/sign-in` (requires `admin.settings.manage`):

* The application's `Client ID` and `Client secret`, registered with the provider.
* The **Enabled** switch. A service appears on sign-in screens only if it is enabled **and** both keys are filled in.
* The Callback URL, which you must copy to the application settings at the provider.

Keys are saved in `config/autoload/auth.local.php`, a file in `.gitignore`, next to the database password. **Do not move them to `auth.global.php`**; that file is included in the repository.

The saved secret is never sent back to the browser: the field is empty, and you only fill it in to replace the secret.

## What happens during login

1. **The account is already linked** — the user signs in, `last_login_at` is updated, and `oauth.login` is written to the log.
2. **The address matches an existing account.** Automatic linking is allowed only if the provider verified the address **and** it is verified on the site. Otherwise, login is refused with an offer to sign in by password and link the service manually. This protects against account takeover: without it, someone could register elsewhere using another person's address.
3. **No account was found** — the “Complete registration” screen asks for a login and address. This is always required: VK may not provide an address, and a display name is rarely a suitable unique login.
4. **Registration is closed** (the `guest` role does not have the `registration.register` permission) — existing accounts can sign in through a provider, but new accounts are not created.

An account created this way **has no password**. This is not an empty password: the password hasher rejects it immediately, so no one can sign in with an “empty password.”

## Linked accounts

The profile section `/profile/accounts` lists linked services and has buttons to link another service or unlink one.

**You cannot unlink the last sign-in method.** If the account has no password and only one service, unlinking is refused: there would be no way to recover access, because password recovery works only when a password exists.

A service whose module was removed appears in the list as “Unavailable.” It can still be unlinked. Disabling the service does not delete database rows, so enabling it again does not lose the links.

## Audit log

The [login audit](login-audit.md) records `oauth.login`, `oauth.register`, `oauth.linked`, and `oauth.unlinked`, with the provider key in the context.

## What the administrator sees

The log is pruned, and the user may unlink a service, so neither answers the question "how did this account come about". The answer is kept in the account itself and in its sessions:

* **`users.registered_via`** — where the account came from: `oauth:github`, `form`, `install`, `api`. Written once when the account is created and never changed. The user card in the panel shows it as "Registered via". A module that creates accounts itself builds the value with `Johncms\Users\RegistrationSource` (`RegistrationSource::api('mobile')->value`) or records a source of its own with `RegistrationSource::of()`.
* **`auth_sessions.auth_provider`** — the service a session was opened through; empty for a password. Passed as the last argument of `SignInManager::signIn()`.
* **The "Linked accounts" block** of the card: the service, the nickname there, when it was linked and last used. The address at the service is shown only to holders of `users.email.view`.
* **The "Sessions" tab** (`/admin/users/{id}/sessions`) — the active sessions with the way each was opened; they can be closed one by one or all at once. Access follows the rule for editing the profile: the `users.profile.edit` permission and not standing below the owner. The address and the full User-Agent are shown to holders of `users.origin.view`, everybody else sees "browser · OS". "Browse as the user" sessions are shown only to holders of `users.impersonate`. The user still does not see them in "My devices", and does see the way each session was opened.

## Round-trip security

`state` is single-use, lives for 10 minutes, and is stored in the PHP session; PKCE is also used. Without these, a callback could be replayed: an attacker could start a flow with their own provider account and send the link to a victim, causing their account to be linked to the victim's account.

The `/auth/{provider}/callback` route is exempt from the CSRF check because the provider does not have our token. `state` and PKCE replace it.
