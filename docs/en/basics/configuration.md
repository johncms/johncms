---
source: 90c92a4b5
---

# Configuration files (configs)

You may have wondered: "Where does JohnCMS keep its settings, and how do I add my own?" Let us take a closer look.

When we looked at the [directory structure](../getting-started/directory-structure.md), we mentioned the [config](../getting-started/directory-structure.md#config) folder. Now let us see what is in it.

The config folder looks roughly like this:

![The configuration files of JohnCMS](<../../.gitbook/assets/image (5).png>)

There are quite a few files, so let us see what each of them does.

## Files in the autoload directory

The autoload directory holds all the configuration files the system loads by itself.\
As you may have noticed, some file names contain **global** and some **local**.\
**global** files are the ones that may be updated by new releases of JohnCMS. We do not recommend editing them: it makes upgrading the CMS harder.

**local** files belong to your site alone. They are not part of the JohnCMS distribution. Some of them are created by the installer, others you can create by hand.

### What if you want to change a setting of a global file?

Simple: create a file with the same name, with local instead of global.

For example, to change the settings of **mail.global.php**, copy it and save the copy as **mail.local.php**. Change the settings you need there, and they override the ones of **mail.global.php**.

::: info
You can change only the settings you need: the others keep their defaults.
:::

Let us look at an example.

### mail.global.php

```php
return [
    'mail' => [
        // Default transport (can be sendmail, smtp, file or memory)
        'transport' => 'sendmail',

        // Transport settings
        'options'   => [
            'smtp' => [
                'name'              => 'localhost.localdomain',
                'host'              => '127.0.0.1',
                'connection_class'  => 'plain',
                'connection_config' => [
                    'username' => 'user',
                    'password' => 'pass',
                ],
            ],
            'file' => [
                'path'     => DATA_PATH . 'mail/',
                'callback' => static function (FileTransport $transport) {
                    return 'Message_' . microtime(true) . '_' . mt_rand() . '.txt';
                },
            ],
        ],
    ],
];
```

Say we need to change the username. This is how:

### mail.local.php

```php
return [
    'mail' => [
        // Transport settings
        'options'   => [
            'smtp' => [
                'connection_config' => [
                    'username' => 'my_user',
                ],
            ],
        ],
    ],
];
```

Now let us see the result.

::: info
The contents of all configuration files can be read like this:

```php
$config = config();
```

It returns the contents of all the configuration files of **config/autoload**.
:::

To get the contents of the mail file, run:

```php
d($config['mail']);
```

It returns:

```php
Array
(
    [transport] => sendmail
    [options] => Array
        (
            [smtp] => Array
                (
                    [name] => localhost.localdomain
                    [host] => 127.0.0.1
                    [connection_class] => plain
                    [connection_config] => Array
                        (
                            [username] => my_user
                            [password] => pass
                        )
                )
            [file] => Array
                (
                    [path] => /Users/maksim/MyProjects/johncms_public/data/mail/
                    [callback] => Closure Object
                        (
                            [parameter] => Array
                                (
                                    [$transport] => 
                                )
                        )
                )
        )
)
```

As you can see, the username in the result is the one from **mail.local.php**.

Feel free to experiment: create a configuration file of your own (global/local), or override the settings of other files.

To try it out, create **test.php** in the **public** folder — it is the root of the site, so only its
files are reachable over HTTP:

```php
<?php

require dirname(__DIR__) . '/system/bootstrap.php';

$config = config();

// Print the mail config
d($config['mail']);
```

Then open site.com/test.php in your browser to see the result (replace site.com with the address of your site).

::: warning
Note.\
Technically you can create configuration files of any structure under any name containing **local.php** or **global.php**, but we recommend meaningful names, with the first key of the array named after the file itself, to avoid confusion and clashes of settings.\
For example, **my.global.php** should return this structure:

```php
return [
    'my' => [
        'name' => 'value',
    ],
];
```
:::

That is it for autoload; now a few words about the other files.

## Other configuration files

constants.php — various constants. You will most likely need USE\_CRON (to send e-mail from cron) and DEBUG, to turn on the debug mode when errors occur or while you develop modules.

notifications.global.php — the templates of notifications. Its settings can be overridden or extended in notifications.local.php.

places.global.php — the places where users are on the site. Its settings can be overridden or extended in places.local.php.

routes.php — the routing setup, described in detail here: [Routing](../../modules/routing.md) (in Russian).
