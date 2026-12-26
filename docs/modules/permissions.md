# Права доступа (permissions)

Кто что может делать на сайте, описывается **правами**. Право — это строковый ключ вида
`<модуль>.<объект>.<действие>` (`forum.post`, `users.ban.manage`), который модуль объявляет сам.
Права выдаются **ролям**, а роли — аккаунтам; редактор ролей находится в `/admin/roles`.

::: warning
**Изменение в 10.0.** Раньше доступ определялся числом `users.rights` (0 — пользователь, 3 —
модератор форума, 9 — супервизор) и настройками `mod_forum`, `mod_guest`, `mod_lib`, `mod_down`,
`mod_reg`, `active`. Ни того, ни другого больше нет: число заменено ролями, настройки — правами
`forum.view`, `forum.post`, `guestbook.view`, `guestbook.post`, `library.view`, `downloads.view`,
`community.view`, `registration.register`. Сравнения с `rights` и чтение `mod_*` в стороннем
модуле нужно переписать на проверку права.
:::

## Проверка права

В коде — через `AccessCheckerInterface`, всегда инъекцией:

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

Второй аргумент `allows()` — объект, о котором идёт речь. Он нужен, когда право зависит не только
от роли: куратор темы модерирует **свою** тему, и об этом спрашивают так:

```php
$this->accessChecker->allows(ForumPermissions::TOPIC_MODERATE, $topic);
```

В шаблонах — функция `can()`:

```twig
{% if can('forum.post') %}
    <a href="/forum/new-topic/{{ id }}/">{{ __('New topic') }}</a>
{% endif %}
```

Целый маршрут закрывается правом в объявлении маршрута, без проверки в контроллере — см.
[Маршрутизация](routing.md).

## Объявление прав модуля

Модуль объявляет свои права провайдером — классом, реализующим `PermissionProviderInterface`.
Тег для контейнера ставится автоматически, отдельной регистрации не требуется (если каталог
`src/Application` загружается целиком).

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
        $group = d__('partners', 'Партнёры');

        return [
            // Пятый аргумент — роли, которым право выдаётся на сайте, где его не настраивали
            // вручную. Пустой список означает «никому по умолчанию».
            new PermissionDefinition(self::VIEW, self::GROUP, d__('partners', 'Смотреть список'), $group, [
                SystemRole::Guest->value,
                SystemRole::User->value,
            ]),
            new PermissionDefinition(self::MANAGE, self::GROUP, d__('partners', 'Управлять списком'), $group),
        ];
    }
}
```

Права появляются в редакторе ролей сгруппированными по `group`, с подписью `label`. Право,
которого нет в каталоге, выдать нельзя — реестр не принимает неизвестные ключи.

После обновления, объявляющего новые права, встроенным ролям их нужно раздать:

```bash
php system/bin/console system:update
```

Команда выполняет полный этап обновления: миграции, синхронизацию деклараций, хуки модулей,
проверку деклараций и очистку кэша. Синхронизация ролей внутри этого этапа создаёт недостающие
встроенные роли и выдаёт им права по умолчанию, сохраняя ручные настройки. Каждое право по
умолчанию выдаётся роли один раз: новое право из обновления роль получит, а право, которое у неё
забрали вручную, обновление не вернёт. При удалении модуля с `--purge` эта отметка стирается, и
повторная установка снова выдаёт его права по умолчанию.

## Иерархия ролей

Право отвечает на вопрос «можно ли делать это», но не на вопрос «кто кого выше». Для второго есть
уровень роли и `RoleLevels`:

```php
$targetLevel = $this->roleLevels->highestGrantedTo($userId);

if ($targetLevel > $this->roleLevels->highest($this->currentUser->identity())) {
    throw new AccessDeniedException();
}
```

Так проверяется, что модератор не редактирует профиль администратора и не банит того, кто стоит
выше. Для списка сразу многих аккаунтов есть `highestGrantedToMany()` — один запрос на страницу
вместо запроса на строку.

Роль уровня 90 и выше (`supervisor`) может всё независимо от выданных прав: это гарантированный
способ вернуться в неправильно настроенный сайт.

## Голосователи (voters)

Ответ «можно» складывается из голосов. Любой `Deny` запрещает, один `Allow` разрешает, вопрос без
голосов запрещён. Так бан перебивает роль, а токен API может урезать администратора. Модуль
добавляет своё правило классом, реализующим `AccessVoterInterface` — например, чтобы разрешить
действие автору объекта:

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

## Перенос настроек существующего сайта

Значения старых настроек доступа переносит в права ролей `system:update` — вместе с должностями,
при первом обновлении с 9.9. То же самое вручную делает команда:

```bash
php system/bin/console auth:migrate-legacy-access
```

Она читает `mod_forum`, `mod_guest`, `mod_lib`, `mod_down`, `mod_reg` и `active` и выдаёт (или
снимает) соответствующие права ролям `guest` и `user`. Это единственное место в системе, которое
права **снимает**: «форум только авторизованным» — это роль `guest` без `forum.view`. Именно
поэтому `system:update` делает перенос один раз, пока ни у кого нет ролей: повторный запуск команды вернул бы роли к тому, что говорят старые настройки,
отменив то, что настроено в `/admin/roles` после переноса. Пока колонка `users.rights` на месте,
команду можно запустить; после её удаления она больше ничего не делает.
