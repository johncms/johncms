---
source: ac274c4cdd
---

# Notifications

As you may know, JohnCMS has had improved notifications since version 9.2. This page explains how they work and how to add your own notifications.

Notifications use the **notifications** database table. It stores all notifications for all site users.

The notification table has these fields:

| Name        | Description                                                                                                                                    |
| ----------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| id          | Notification ID                                                                                                                                |
| module      | Name of the module that added the notification. (**required**)                                                                                 |
| event\_type | Name of the event type that caused the notification. (**required**)                                                                             |
| user\_id    | User for whom the notification is intended. (**required**)                                                                                     |
| sender\_id  | ID of the user who initiated the notification. (optional)                                                                                     |
| entity\_id  | ID of the entity associated with the notification (for example, the forum post that caused it). Optional.                                     |
| fields      | Array of fields available in the notification template.                                                                                        |
| read\_at    | Time when the notification was read.                                                                                                           |

### How notifications work:

* A module adds a notification to the system and associates it with the module, event type, and user it is intended for.
* When a user opens the site, the system selects that user's notifications where `read_at = NULL` (that is, unread notifications).
* When the user opens the notifications page, the system builds a list using the configured template. The notifications shown on the page are then marked as read.

### Adding notifications:

Notifications must have a module name, event type, and the user they are intended for.

Here is an example of adding a notification:

```php
(new \Johncms\Notifications\Notification())->create(
    [
        'module'     => 'my_the_best_module',
        'event_type' => 'my_module_event1',
        'user_id'    => 1,
        'sender_id'  => 1,
        'entity_id'  => null,
        'fields'     => [
            'variable' => 'Hello! This is'
        ],
    ]
);
```

This code adds a notification for the **my\_the\_best\_module** module and the **my\_module\_event1** event type.

Why do we need the module name and event type?\
They let the system display notifications using the configured template.

### Notification templates:

Notification templates are configured in **config/notifications.local.php**. If this file does not exist, rename **notifications.local.php.example** to **notifications.local.php**.

The template file must have this structure:

```php
return [
    // Example notification templates for modules
    'my_the_best_module' => [
        'name'   => 'My best module!',
        'events' => [
            'my_module_event1' => [
                'name'    => 'New message',
                'message' => 'Message text! #variable# additional text',
            ],
            'my_module_event2' => [
                'name'    => 'New post',
                'message' => 'Notification text! #variable# additional text',
            ],
        ],
    ],
];
```

As you can see, it uses the module name and event type.

Here is what the notification we added above looks like.

![Notification display example](../../.gitbook/assets/image.png)

The screenshot shows a notification with the **my\_module\_event1** type. The **#variable#** placeholder in its text was replaced with the value passed in the **fields** array when the notification was created.
