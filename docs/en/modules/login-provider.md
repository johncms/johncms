---
source: b09594cd7b
---

# Custom sign-in provider

A module can add sign-in through another service — Discord, Mail.ru, Telegram, or anything else — without changing the core. Routes, `state`, PKCE, account linking and session creation stay in the core; the module handles only its service.

## The typical case: OAuth 2.0

An `AbstractOAuth2Provider` subclass consists of three URLs and field mapping:

```php
namespace Vasya\Discord\Infrastructure\Auth;

use Johncms\Auth\External\AbstractOAuth2Provider;
use Johncms\Auth\External\ExternalIdentityDTO;

final class DiscordProvider extends AbstractOAuth2Provider
{
    public function key(): string
    {
        // The key appears in the URL, configuration and user_identities table. It cannot be renamed.
        return 'discord';
    }

    public function label(): string
    {
        return 'Discord';
    }

    protected function authorizeUrl(): string
    {
        return 'https://discord.com/oauth2/authorize';
    }

    protected function tokenUrl(): string
    {
        return 'https://discord.com/api/oauth2/token';
    }

    protected function userInfoUrl(): string
    {
        return 'https://discord.com/api/users/@me';
    }

    protected function scope(): string
    {
        return 'identify email';
    }

    protected function mapIdentity(array $userInfo, array $token): ExternalIdentityDTO
    {
        return new ExternalIdentityDTO(
            providerUserId: (string) $userInfo['id'],
            email: $userInfo['email'] ?? null,
            emailVerified: (bool) ($userInfo['verified'] ?? false),
            nickname: $userInfo['username'] ?? null,
        );
    }
}
```

Register it in the module's `config/services.php`:

```php
$services->set(DiscordProvider::class)->autowire()->autoconfigure();
```

The core adds the `johncms.auth.external_provider` tag automatically to everything implementing `ExternalIdentityProviderInterface`, provided the service is declared with `autoconfigure()` (the same applies to `$services->load(...)` for a whole directory). Without autoconfiguration, add the tag explicitly:

```php
$services->set(DiscordProvider::class)->tag('johncms.auth.external_provider');
```

The module does not need routes: `/auth/discord` and `/auth/discord/callback` belong to the core and use the key as a parameter. The administrator enters application keys at `/admin/settings/sign-in` and gets the callback URL there.

## An unusual case

If the service does not use the authorization code flow — Telegram Login Widget (a signed payload, no `code`), Steam (OpenID 2.0) — implement `ExternalIdentityProviderInterface` directly. The contract is deliberately not tied to OAuth2 and describes two points: where to send the user and what to do when they return.

If the service needs something else from the callback — VK ID, for example, requires `device_id` from it in the token request — override `exchangeCode()`. Its third argument is `ExternalCallbackDTO`.

The provider **does not receive `Request`**: HTTP types do not leave the HTTP layer, and the provider is an adapter to an external API. The core controller builds `ExternalCallbackDTO` from request parameters and passes it with `ExternalAuthContextDTO` (callback URL, `state`, PKCE verifier).

## About `emailVerified`

This flag determines whether an account is **linked automatically** to an existing account with the same address. Set it to `true` only if the service really verifies the address. A mistake here allows someone to take over another user's account by registering with the provider using the victim's address.

## Translations

The button label is an ordinary string in the module's gettext domain (`d__('discord', '...')`), or simply the service name, which is not translated.

## What must not be broken

The provider does not control the flow: it does not see the request, store `state`, create a session or decide which account to link the identity to. The most it can break is its own button.
