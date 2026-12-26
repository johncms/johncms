---
source: 410b69706f
---

# Access permissions

**Permissions** describe who can do what on the site. A permission is a string key such as `<module>.<object>.<action>` (`forum.post`, `users.ban.manage`), declared by a module. Permissions are granted to **roles**, and roles to accounts; the role editor is at `/admin/roles`.

::: warning
**Changed in 10.0.** Access used to be determined by the `users.rights` number (0 — user, 3 — forum moderator, 9 — supervisor) and the `mod_forum`, `mod_guest`, `mod_lib`, `mod_down`, `mod_reg`, `active` settings. Neither exists any longer: the number was replaced by roles, and the settings by the `forum.view`, `forum.post`, `guestbook.view`, `guestbook.post`, `library.view`, `downloads.view`, `community.view`, `registration.register` permissions. Replace comparisons with `rights` and reads of `mod_*` in third-party modules with permission checks.
:::

## Checking a permission

In code, use `AccessCheckerInterface`, always through injection:

```php
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Forum\Application\Services\ForumPermissions;

final readonly class PostMessageUseCase
{
    public function __construct(private AccessCheckerInterface $accessChecker)
    {
    }

    public function execute(): void
    {
        if (! $this->accessChecker->allows(ForumPermissions::POST)) {
            throw new AccessDeniedException();
        }
    }
}
```

The second argument of `allows()` is the subject of the permission. It is needed when access depends on more than the role: a topic curator moderates **their own** topic, for example:

```php
$this->accessChecker->allows(ForumPermissions::TOPIC_MODERATE, $topic);
```

In templates, use the `can()` function:

```twig
{% if can('forum.post') %}
    <a href="/forum/new-topic/{{ id }}/">{{ __('New topic') }}</a>
{% endif %}
```

A whole route can be protected by a permission in its declaration, without checking it in the controller — see [Routing](routing.md).

## Declaring module permissions

A module declares its permissions through a provider, a class implementing `PermissionProviderInterface`. The container tag is added automatically; no separate registration is needed if the `src/Application` directory is loaded as a whole.

```php
<?php

declare(strict_types=1);

namespace Mysite\Partners\Application\Services;

use Johncms\Auth\Authorization\PermissionDefinition;
use Johncms\Auth\Authorization\PermissionProviderInterface;
use Johncms\Auth\Authorization\SystemRole;

final class PartnersPermissions implements PermissionProviderInterface
{
    public const GROUP = 'partners';

    public const VIEW = 'partners.view';
    public const MANAGE = 'partners.manage';

    public function permissions(): iterable
    {
        $group = d__('partners', 'Partners');

        return [
            // The fifth argument lists roles granted this permission by default on a site where it was not set manually.
            // An empty list means "no one by default".
            new PermissionDefinition(self::VIEW, self::GROUP, d__('partners', 'View list'), $group, [
                SystemRole::Guest->value,
                SystemRole::User->value,
            ]),
            new PermissionDefinition(self::MANAGE, self::GROUP, d__('partners', 'Manage list'), $group),
        ];
    }
}
```

Permissions appear in the role editor grouped by `group`, with the `label` caption. A permission that is not in the catalog cannot be granted: the registry rejects unknown keys.

After an update that declares new permissions, grant them to built-in roles:

```bash
php system/bin/console system:update
```

The command runs the full update stage: migrations, declaration synchronization, module hooks, declaration checks and cache clearing. Role synchronization in this stage creates missing built-in roles and grants them the default permissions while preserving manual settings. Each default permission is given to a role once: a role gets a permission that arrives with an update, but an update does not bring back a permission that was taken away by hand. Uninstalling a module with `--purge` clears that record, and installing it again grants its default permissions anew.

## Role hierarchy

A permission answers “is this allowed?” but not “who ranks above whom?” Role level and `RoleLevels` handle the latter:

```php
$targetLevel = $this->roleLevels->highestGrantedTo($userId);

if ($targetLevel > $this->roleLevels->highest($this->currentUser->identity())) {
    throw new AccessDeniedException();
}
```

This checks that a moderator does not edit an administrator's profile or ban someone above them. For many accounts at once, `highestGrantedToMany()` makes one query per page instead of one per row.

A role at level 90 or higher (`supervisor`) can do anything regardless of its granted permissions. This guarantees a way back into a misconfigured site.

## Voters

The answer “allowed” is determined by votes. Any `Deny` rejects, one `Allow` permits, and no votes means denial. Thus a ban overrides a role, and an API token can restrict an administrator. A module adds a rule with a class implementing `AccessVoterInterface`, for example to allow an object's author to act:

```php
final readonly class TopicCuratorVoter implements AccessVoterInterface
{
    public function supports(string $permission, mixed $subject): bool
    {
        return $permission === ForumPermissions::TOPIC_MODERATE && $subject instanceof ForumTopic;
    }

    public function vote(Identity $identity, string $permission, mixed $subject): Vote
    {
        return array_key_exists($identity->userId, (array) $subject->curators) ? Vote::Allow : Vote::Abstain;
    }
}
```

## Migrating access settings on an existing site

`system:update` migrates the old access settings to role permissions, together with ranks, during the first update from 9.9. This command does the same by hand:

```bash
php system/bin/console auth:migrate-legacy-access
```

It reads `mod_forum`, `mod_guest`, `mod_lib`, `mod_down`, `mod_reg` and `active`, then grants or removes the corresponding permissions for the `guest` and `user` roles. This is the only place in the system that **removes** permissions: “forum for signed-in users only” means the `guest` role has no `forum.view`. That is why `system:update` does it once, while no account has a role: running the command again would reset roles to match the old settings, undoing changes made in `/admin/roles` after migration. The command works while the `users.rights` column exists; after the column is removed, it does nothing.
