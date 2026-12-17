---
source: 435be0bb5f
---

# Database connection settings

Like many other systems, JohnCMS uses a database. When you install the system, the file **config/autoload/database.local.php** is created. It stores the database connection settings.

By default, it currently looks like this:

```php
array (
    'db_host' => 'localhost',
    'db_name' => 'johncms',
    'db_user' => 'database_user',
    'db_pass' => 'password',
  ),
);
```

This is the minimum set of parameters the system needs to work. In some cases, you may need additional parameters, such as a port and driver. The full connection configuration currently looks like this:

```php
array (
    'db_driver' => 'mysql',
    'db_host' => 'localhost',
    'db_name' => 'johncms',
    'db_user' => 'database_user',
    'db_pass' => 'password',
    'db_port' => '3306',
  ),
);
```

The **db_port** parameter specifies the port used to connect to the database. The **db_driver** parameter specifies the database driver.

::: info
MySQL 5.6.4 and later are fully supported.
:::
