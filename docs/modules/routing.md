# Маршрутизация (роутинг)

В JohnCMS маршрутизация построена на `Johncms\Router\RouteCollection` и `Symfony Routing`.

Эта страница описывает текущий подход: как объявлять маршруты, как подключать middleware, какие бывают обработчики и как происходит dispatch.

## Где описываются маршруты

Маршруты загружаются в следующем порядке:

1. `config/routes.php` — глобальные/системные маршруты (зарезервирован для ядра)
2. `modules/{vendor}/{name}/config/routes.php` — маршруты каждого модуля (подхватываются автоматически)

Каждый модуль регистрирует свои маршруты в `config/routes.php` внутри папки модуля. Файл подхватывается автоматически — вручную подключать его не нужно.

## Базовый пример маршрута

Файл `modules/{vendor}/{name}/config/routes.php` должен возвращать callable:

```php
<?php

declare(strict_types=1);

use Johncms\Router\RouteCollection;
use Mysite\Partners\Application\Controllers\PartnersController;

return static function (RouteCollection $router): void {
    $router->get('/partners', PartnersController::class)->name('partners.index');
    $router->map(['GET', 'POST'], '/feedback', FeedbackController::class)->name('feedback');
};
```

::: warning
**Изменение в 10.0.** Раньше файл получал вторым аргументом `Johncms\System\Users\User`, и маршруты для персонала объявлялись внутри `if ($user->rights >= 7)`. Теперь аргумент один: коллекция маршрутов одинакова для всех посетителей, а кого пускать — решает middleware (см. «Доступ к маршруту»). Сторонним модулям нужно убрать второй параметр из сигнатуры и переписать условия на `permission()` / `RequireAuthMiddleware`.
:::

## Доступ к маршруту

Маршрут объявляется всегда, а ограничение доступа описывается рядом с ним.

### Право на маршрут

```php
use Mysite\Partners\Application\Services\PartnersPermissions;

$router->get('/admin/partners', PartnersAdminController::class)
    ->name('partners.admin')
    ->permission(PartnersPermissions::MANAGE);
```

`permission()` кладёт ключ права в атрибут маршрута; ядро само подключает `RequirePermissionMiddleware`, который его читает. Ответ посетителю без права — **403**, гостю — редирект на `/login`. Если сам факт существования маршрута скрывать важнее, чем честно ответить, — `->permission('...', hidden: true)`, тогда вместо 403 будет 404.

Право должно быть объявлено провайдером модуля (класс, реализующий `PermissionProviderInterface`), иначе выдать его в редакторе ролей будет нечем.

То же самое можно задать сразу на группу — право получат все её маршруты, кроме тех, что назвали своё:

```php
$admin = $router->group('', static function (RouteCollection $router): void {
    $router->get('/admin/partners', PartnersAdminController::class)->name('partners.admin');
    $router->post('/admin/partners', [PartnersAdminController::class, 'save'])->name('partners.admin.save');
});
$admin->permission(PartnersPermissions::MANAGE);
```

### Маршрут только для авторизованных

Когда никакого права не нужно, а нужна только сессия:

```php
use Johncms\Http\Middleware\RequireAuthMiddleware;

$router->post('/partners/subscribe', SubscribeController::class)
    ->name('partners.subscribe')
    ->addMiddleware(RequireAuthMiddleware::class);
```

### Раздел панели администратора

Маршруты раздела в админке объявляются с `->adminArea()` — на группе или на отдельном маршруте:

```php
$admin = $router->group('', static function (RouteCollection $router): void {
    $router->get('/admin/partners', PartnersAdminController::class)->name('partners.admin');
});
$admin->permission(PartnersPermissions::MANAGE)->adminArea();
```

Это даёт странице переводы, на которых написаны макет панели и её меню, и первое звено цепочки навигации. Без `adminArea()` страница отрисуется, но всё меню вокруг неё останется на английском.

Ещё `adminArea()` закрывает страницу входом в панель: ядро требует `admin.access` поверх права маршрута, а гостя отправляет на `/admin/login`. Само `admin.access` открывает только главную панели, свои уведомления и выход — каждый экран просит своё право, как `PartnersPermissions::MANAGE` выше. Поэтому вход в панель можно выдать модератору одного модуля: в меню он увидит только те пункты, чьи экраны может открыть. Единственная страница панели без этой проверки — экран входа, он объявлен с `->withoutAdminAccess()`.

::: warning
Настройки группы — middleware, `permission()`, `adminArea()` — **не** передаются во вложенную группу: группа внутри группы объявляет их заново.
:::

::: info
**Конвенция завершающего слэша.** Маршруты принято регистрировать **без** завершающего слэша (`/partners`), а в ссылках (в шаблонах и контроллерах) — использовать слэш (`/partners/`). Перед сопоставлением путь запроса нормализуется (`Johncms\Http\RequestPathNormalizer`): декодируется и лишается завершающего слэша, поэтому оба варианта работают.
:::

## Именованные маршруты

Маршруту можно задать имя с помощью метода `name()`. Имя используется как внутренний идентификатор маршрута в системе.

```php
$router->map(['GET', 'POST'], '/guestbook', GuestbookController::class)->name('guestbook.index');
```

Рекомендуется именовать маршруты по схеме `модуль.действие` (например `guestbook.index`, `guestbook.edit`, `admin.contacts.save`). Это соглашение используется во всех штатных модулях. `name()` можно комбинировать с другими методами (`requirements()`, `addMiddleware()` и т.д.) в цепочке вызовов.

## Параметры и ограничения

Маршрут может содержать параметры и ограничения через `requirements()`:

```php
$router
    ->map(['GET', 'POST'], '/contacts/{city}/{id}/{street}', ContactsController::class)
    ->defaults([
        'city' => null,
        'id' => null,
        'street' => null,
    ])
    ->requirements([
        'id' => '\\d+',
    ]);
```

Также поддерживаются пресеты в пути:

* `{id:number}`
* `{article_code:slug}`
* `{category:path}`

Примеры можно посмотреть в файлах `modules/*/*/config/routes.php`.

## Язык в адресе

Обычно язык страницы выбирает посетитель: в меню языков (параметр `?setlng=`), в профиле или настройками браузера. Адрес у страницы при этом один на все языки. Если же текст страницы переведён и у каждого перевода должен быть свой адрес — чтобы поисковик проиндексировал все языки, — язык можно указать в пути параметром `{_locale}` (константа `Route::LOCALE_PARAMETER`):

```php
use Johncms\Router\Route;

$router->get('/{_locale}/about', AboutController::class)
    ->requirements([Route::LOCALE_PARAMETER => 'en|ru|uk'])
    ->name('about.localized');
```

Страница по такому адресу открывается на языке из пути, что бы посетитель ни выбрал раньше, и этот язык запоминается для следующих страниц — так же, как после `?setlng=`. Язык, которого нет среди включённых на сайте, отвечает 404. `requirements()` ограничивает адрес языками, на которые страница переведена: без него маршрут перехватит любой путь из одного сегмента.

Чтобы поисковик связал переводы между собой, а меню языков вело на них, страница перечисляет их через `Johncms\Seo\AlternateLinks`: шаблон выводит `<link rel="alternate" hreflang>`, а меню языков ведёт на перевод вместо переключения языка текущего адреса:

```php
use Johncms\Seo\AlternateLinks;

// в конструкторе: AlternateLinks $alternateLinks, CanonicalUrlBuilder $canonicalUrls

foreach (['en', 'ru', 'uk'] as $language) {
    $this->alternateLinks->add($language, $this->canonicalUrls->build($request, '/' . $language . '/about/'));
}
// Страница для посетителя, чьего языка среди переводов нет.
$this->alternateLinks->add(AlternateLinks::DEFAULT, $this->canonicalUrls->build($request, '/about/'));
```

Язык, на который страница не переведена, в меню не ссылка, а кнопка формы: ссылку с `?setlng=` поисковик обходил бы на каждой странице. Форма открывает страницу `AlternateLinks::DEFAULT` с `?setlng=`: на переведённом адресе язык из пути перебил бы выбор посетителя. Поэтому `DEFAULT` нужен всегда — без него меню переключает язык текущего адреса.

::: warning
Каждый перевод перечисляет один и тот же набор адресов, включая себя: поисковик учитывает связь, только когда её подтверждают обе страницы. Не делайте отдельных адресов для страниц, где переведён только интерфейс, а текст один на всех языках, — поисковик сочтёт их копиями.
:::

## Middleware на маршрутах

Middleware — это промежуточный обработчик между совпавшим маршрутом и его handler. Он получает `Request`, может выполнить проверку/подготовку и передать управление дальше через `$next($request)`.

Обычно middleware используют для:

* проверки доступа (права, авторизация, владение ресурсом)
* валидации обязательных условий перед действием
* логирования и других сквозных задач

### Middleware для конкретного маршрута

Добавление middleware к одному маршруту:

```php
use Johncms\Modules\Guestbook\Application\Controllers\ClearGuestbookController;
use Johncms\Modules\Guestbook\Application\Middlewares\GuestbookCleanAccessMiddleware;

$router
    ->map(['GET', 'POST'], '/guestbook/clean', ClearGuestbookController::class)
    ->addMiddleware(GuestbookCleanAccessMiddleware::class);
```

Можно указывать несколько middleware, они будут вызваны по порядку добавления.

### Middleware для группы/коллекции маршрутов

Можно добавить middleware сразу на коллекцию (например, в группе):

```php
$router->group('/guestbook', static function (\Johncms\Router\RouteCollection $group): void {
    $group->addMiddleware(GuestbookCommonAccessMiddleware::class);

    $group->get('/edit/{id:number}', EditEntryController::class);
    $group->post('/reply/{id:number}', ReplyController::class);
});
```

Такой middleware будет применяться ко всем маршрутам внутри этой коллекции.

### Допустимые типы middleware

Middleware может быть:

* классом (получается из контейнера), реализующим `Johncms\Router\MiddlewareInterface`
* callable

Контракт middleware для класса:

```php
public function handle(Request $request, callable $next): Response;
```

Пример класса middleware:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Middlewares;

use Johncms\Http\Request;
use Johncms\Router\MiddlewareInterface;
use Symfony\Component\HttpFoundation\Response;

final class GuestbookCleanAccessMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, callable $next): Response
    {
        // Параметры совпавшего маршрута доступны как атрибуты запроса
        $params = $request->attributes->all();

        // Если условие не выполнено, можно прервать цепочку (throw/return)
        // throw new \Johncms\Exceptions\PageNotFoundException();

        return $next($request);
    }
}
```

Пример callable middleware:

```php
$router
    ->get('/partners', Mysite\Partners\Application\Controllers\PartnersController::class)
    ->addMiddleware(static function (\Johncms\Http\Request $request, callable $next): \Symfony\Component\HttpFoundation\Response {
        return $next($request);
    });
```

### Порядок выполнения

При обработке совпавшего маршрута выполняется цепочка:

1. middleware коллекции/группы
2. middleware самого маршрута
3. handler маршрута

Если middleware не вызывает `$next($request)`, цепочка останавливается и handler не будет вызван.

## Кэш маршрутов

Коллекция маршрутов не зависит от посетителя, поэтому её можно собрать один раз. В
`config/constants.php`:

```php
const CACHE_ROUTES = true;
```

При включённом кэше маршруты один раз выгружаются в `data/cache/routes.php` (обычный массив,
который попадает в opcache), и файлы `config/routes.php` больше не читаются на каждый запрос.
После изменения маршрутов файл нужно удалить — или выполнить `php system/bin/console cache:clear`.

::: info
Обработчик и middleware маршрута при этом должны быть данными: строкой с именем класса или
массивом `[Класс::class, 'метод']`. Замыкание выгрузить нельзя — такой маршрут ломает кэш, о чём
в лог попадёт предупреждение, а сайт продолжит работать без кэша.
:::

## Какие обработчики поддерживаются

В маршруте можно указать:

1. Invokable-контроллер (`SomeController::class` с методом `__invoke()`)
2. Массив `[ControllerClass::class, 'method']`

В обоих случаях контроллер берётся из контейнера — значит, он должен быть объявлен в `config/services.php` модуля. Вызовом занимаются `ActionInvoker` и `MiddlewareDispatcher` внутри `Johncms\Http\Kernel`.

## Как работает dispatch

Запрос обрабатывает `Johncms\Http\Kernel`; `public/index.php` только собирает запрос и передаёт его ядру.

1. `SymfonyRouteMatcher::dispatch()` нормализует путь и пытается сопоставить маршрут
2. При `FOUND`:
   * route params кладутся в request
   * подключаются переводы модуля, которому принадлежит маршрут
   * запускается цепочка middleware
   * вызывается handler
3. При `METHOD_NOT_ALLOWED` возвращается `405 Method Not Allowed`
4. При `NOT_FOUND` вызывается `pageNotFound()`

## Типовые ошибки

### 404 Not Found

Причины:

* путь не совпадает с шаблоном маршрута
* route params не прошли `requirements`
* маршрут не зарегистрирован в `modules/{vendor}/{name}/config/routes.php`

### 405 Method Not Allowed

Причина:

* URL найден, но HTTP-метод не разрешен для маршрута (например, `POST` вместо `GET`).

### Ошибка middleware

Причины:

* middleware-класс не зарегистрирован в контейнере (`config/services.php` модуля)
* middleware не callable и не реализует `MiddlewareInterface`

В этом случае `MiddlewareDispatcher` выбросит `InvalidArgumentException`.

## См. также

* [Создание модуля](creating-a-module.md)
* [Структура модуля](structure.md)
* [Конфигурационные файлы (configs)](../basics/configuration.md)
* [Проблемы и их решение](../basics/troubleshooting.md)
