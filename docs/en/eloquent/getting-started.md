---
source: c2c9e24d6d
---

# General information and getting started

## Introduction

Eloquent, an object-relational mapper (ORM), is a simple implementation of the Active Record pattern for working with databases. Each table has a corresponding model class used to work with that table. Models let you query table data and insert, update, and delete records.

## Defining models

To start, create an Eloquent model. All Eloquent models extend **Illuminate\Database\Eloquent\Model**.\
Suppose we are building a blog module. Create the basic module structure as [described here](../modules/creating-a-module.md). Use **mysite** as the vendor and **blog** as the module name. The module directory will be `modules/mysite/blog`.\
Module classes are stored in the **src** directory. Put models in **src/Domain/Models**.\
Class autoloading is configured through PSR-4 in the module manifest, the `module.php` file:

```php
'autoload' => ['psr-4' => ['Mysite\\Blog\\' => 'src/']],
```

The namespace is on the left, and the directory inside the module that contains classes in that namespace is on the right.\
Create a `posts` table with roughly these fields:

* id
* user\_id
* name
* text
* created\_at
* updated\_at

Example table creation query:

```sql
CREATE TABLE `posts`
(
    `id`         INT          NOT NULL AUTO_INCREMENT,
    `user_id`    INT          NOT NULL,
    `name`       VARCHAR(255) NOT NULL,
    `text`       LONGTEXT     NULL DEFAULT NULL,
    `created_at` TIMESTAMP    NULL DEFAULT NULL,
    `updated_at` TIMESTAMP    NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    INDEX `user_id` (`user_id`)
) ENGINE = InnoDB;
```

Now create the model.\
In **src/Domain/Models**, create a **Post.php** file with the following contents:

::: code-group
```php [src/Domain/Models/Post.php]
<?php

namespace Mysite\Blog\Domain\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Builder
 */
class Post extends Model
{

}
```
:::

The model is now ready and can be used.

### Table names

Note that we did not specify which table Eloquent should associate with the model. If the name is not specified explicitly, Eloquent uses the lowercase, plural, snake-case form of the class name, according to convention. In this case, Eloquent assumes that the `Post` model stores its data in the `posts` table. You can specify any table by defining the `table` property in the model class:

```php
<?php

namespace Mysite\Blog\Domain\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Builder
 */
class Post extends Model
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'my_table';

}
```

### Primary keys

Eloquent also assumes that each table has a primary key named `id`. You can define the `$primaryKey` property to specify a different name.\
Eloquent also assumes that the primary key is an incrementing number and automatically casts it to `int`. To use a non-incrementing or non-numeric primary key, set your model's public `$incrementing` property to `false`.

### Timestamps

By default, Eloquent expects your tables to have `created_at` and `updated_at` columns. To prevent Eloquent from handling them automatically, set the model class's `$timestamps` property to `false`:

```php
<?php

namespace Mysite\Blog\Domain\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Builder
 */
class Post extends Model
{
    /**
     * Whether the model uses timestamps.
     *
     * @var bool
     */
    public $timestamps = false;

}
```

To change the timestamp format, set your model's `$dateFormat` property. It determines how timestamp attributes are stored in the database and how they are formatted when the model is serialized to an array or JSON:

```php
<?php

namespace Mysite\Blog\Domain\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Builder
 */
class Post extends Model
{
    /**
     * The model timestamp storage format.
     *
     * @var string
     */
    protected $dateFormat = 'U';

}
```

To change the names of the columns that store timestamps, define the `CREATED_AT` and `UPDATED_AT` constants:

```php
<?php

namespace Mysite\Blog\Domain\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Builder
 */
class Post extends Model
{
    const CREATED_AT = 'creation_date';
    const UPDATED_AT = 'last_update';
}
```

### Retrieving models

After creating a model and its associated table, you can start retrieving data from your database. Each Eloquent model acts as a powerful query builder for its associated table. For example:

```php
$post = new \Mysite\Blog\Domain\Models\Post();
$all_posts = $post->all();

foreach ($all_posts as $post) {
    echo $post->name . '<br>';
}
```

This code prints all records from the `posts` table.

### Adding additional constraints

The Eloquent `all` method returns all results from the model's table. Since Eloquent models work as a query builder, you can also add constraints to the query and then use the `get` method to retrieve the results:

```php
$post = new \Mysite\Blog\Domain\Models\Post();
$all_posts = $post->where('user_id', '=', 1)
    ->orderBy('name', 'desc')
    ->get();

foreach ($all_posts as $post) {
    echo $post->name . '<br>';
}
```

::: info
All methods available on the query builder are also available when working with Eloquent models. You can use any of them in Eloquent queries.
:::
