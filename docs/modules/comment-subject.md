---
description: Как модуль подключает к своим объектам комментарии ядра и сообщает, кто может читать обсуждение
---

# Комментарии к объектам модуля

У файлов загрузок, статей библиотеки, фото альбомов, новостей и гостевой профиля одни и те же комментарии — комментарии ядра. Модулю не нужно писать свою таблицу, формы, модерацию, ответы и уведомления: он описывает свой объект, а остальное делает ядро.

## Объект обсуждения

Реализуйте интерфейс `Johncms\Comments\CommentSubjectInterface`. Контейнер сам находит такие классы по интерфейсу, регистрировать их отдельно не нужно.

| Метод | Что делает |
|---|---|
| `type()` | ключ вида объекта, хранится с каждым комментарием: до 32 символов, никогда не переименовывается |
| `find(int $id)` | объект в виде `CommentSubjectDTO` или `null`, если его нет или **текущий** посетитель не может его видеть |
| `hiddenIds()` | объекты, которые текущий посетитель не видит, — их комментарии не попадут в ленты последних комментариев; `null`, если он не видит ни одного |
| `commentsChanged(int $id, int $delta)` | число комментариев объекта изменилось на `$delta`; вызывается внутри транзакции |
| `discussionViewed(CommentSubjectDTO $subject)` | посетитель открыл обсуждение: можно отметить новые комментарии прочитанными |

В `CommentSubjectDTO` модуль говорит, как объект называется (`title`), где он (`url`) и где его обсуждение (`discussionUrl`), чей он (`ownerId`), открыто ли обсуждение (`open`), может ли владелец удалять и править комментарии, какие хлебные крошки показать.

Маршруты обсуждения модуль объявляет у себя, под своим адресом:

```php
CommentRoutes::register($router, '/blog/post/{id:number}/comments', BlogCommentSubject::TYPE, 'blog.comments');
```

Когда модуль удаляет свои объекты, он удаляет и их комментарии — в той же транзакции:

```php
$this->comments->deleteForSubjects(BlogCommentSubject::TYPE, $postIds);
```

## Кто может читать обсуждение

`find()` и `hiddenIds()` отвечают за **текущего** посетителя. Но иногда ядру нужно знать то же самое о другом человеке. Например, в комментарии упомянули `@login` — уведомление можно отправить, только если этот участник сам может прочитать обсуждение. Иначе уведомление выдаст то, что от него скрыто: подпись фото в закрытом альбоме, статью на премодерации.

Для этого объект реализует второй интерфейс — `Johncms\Comments\CommentAudienceInterface`:

```php
public function visibleTo(Identity $identity, int $id): bool;
```

`$identity` — участник, о котором спрашивают, а не текущий посетитель. Поэтому права проверяются через `allowsFor($identity, ...)`, а не через `allows(...)`, и `CurrentUser` здесь не используется.

```php
<?php

declare(strict_types=1);

namespace Mysite\Blog\Application\Comments;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Identity;
use Johncms\Comments\CommentAudienceInterface;
use Johncms\Comments\CommentSubjectInterface;
use Mysite\Blog\Application\Services\BlogPermissions;
use Mysite\Blog\Domain\Repository\PostRepositoryInterface;

final readonly class BlogCommentSubject implements CommentSubjectInterface, CommentAudienceInterface
{
    public const string TYPE = 'blog';

    public function __construct(
        private PostRepositoryInterface $posts,
        private AccessCheckerInterface $access,
    ) {
    }

    // type(), find(), hiddenIds(), commentsChanged(), discussionViewed() ...

    /** Опубликованный пост читают все; черновик — только автор и модераторы. */
    public function visibleTo(Identity $identity, int $id): bool
    {
        $post = $this->posts->findById($id);
        if ($post === null) {
            return false;
        }

        return $post->published
            || $post->user_id === $identity->userId
            || $this->access->allowsFor($identity, BlogPermissions::MODERATE);
    }
}
```

Правила `visibleTo()` должны совпадать с правилами `find()`: кто открывает обсуждение на сайте, тот и получает уведомление о нём.

Интерфейс необязательный. Если объект его не реализует, ядро считает, что о его обсуждении никому ничего сообщать нельзя: упоминания в таких комментариях сохраняются в тексте, но никого не уведомляют. Так модуль, который не задумывался о видимости, ничего не раскроет.

Метод вызывается на каждого упомянутого участника, а их в одном комментарии немного (по умолчанию не больше пяти), поэтому простой запрос в базу здесь допустим.

## Упоминания

Участник пишет в комментарии `@login` — для авторизованных это превращается в ссылку на профиль, а упомянутый получает уведомление. Модулю для этого ничего делать не нужно, кроме `CommentAudienceInterface`: проверку числа упоминаний, уведомления, их отзыв при удалении комментария и защиту от спама ядро берёт на себя.

Ограничения настраиваются в `config/autoload/system.global.php`, ключ `mentions`:

| Ключ | По умолчанию | Что ограничивает |
|---|---|---|
| `max_per_text` | 5 | сколько участников можно упомянуть в одном тексте; больше — форма вернёт ошибку |
| `per_hour` | 30 | сколько уведомлений об упоминаниях автор может отправить за час |
| `min_account_age_hours` | 24 | сколько часов аккаунту должно быть, чтобы его упоминания уведомляли |

`0` выключает ограничение. Персонал с правом `system.mentions.unlimited` не ограничен по часу и возрасту аккаунта.
