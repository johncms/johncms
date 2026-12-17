---
source: 66b09036ec
---

# Inserting records (insert)

The query builder can insert records into a database. It saves you from writing SQL queries yourself: you use PHP's object-oriented features instead. If you use an IDE, code completion can make this much easier.

To work with the database, get a connection object as follows:

```php
$connection = \Illuminate\Database\Capsule\Manager::connection();
```

The examples below show how to insert data into a database table with this structure:

![Structure of the test_table table](<../../.gitbook/assets/image (11).png>)

## Inserting a row

Here is a simple example of inserting a row into the **test_table** table.

```php
$connection->table('test_table')->insert(
    [
        'name' => 'test name',
        'text' => 'text text text',
    ]
);
```

This code inserts a row into the database. The `table` method takes the name of the table, and the `insert` method takes an associative array. Each key is a column name in **test_table**, and each value is the value to insert.

## Inserting a row and getting its ID

Often, you also need the ID of the inserted record. Use `insertGetId` instead of `insert` and assign its result to a variable:

```php
$id = $connection->table('test_table')->insertGetId(
    [
        'name' => 'test name',
        'text' => 'text text text',
    ]
);
```

After this code runs, `$id` contains the ID of the inserted record.

## Inserting multiple rows into a table

You can also insert several rows into a database table at once.

```php
$connection->table('test_table')->insert(
    [
        [
            'name' => 'test name 1',
            'text' => 'text text text 1',
        ],
        [
            'name' => 'test name 2',
            'text' => 'text text text 2',
        ],
        [
            'name' => 'test name 3',
            'text' => 'text text text 3',
        ],
    ]
);
```

This code inserts three rows into `test_table`. Pass an array of records to the `insert` method.

## Inserting while ignoring errors

Sometimes you need to insert records but ignore ones with existing unique column values. Consider this example:

```php
$connection->table('test_table')->insertOrIgnore(
    [
        [
            'id'   => 1,
            'name' => 'test name 1',
            'text' => 'text text text 1',
        ],
        [
            'id'   => 2,
            'name' => 'test name 2',
            'text' => 'text text text 2',
        ],
        [
            'id'   => 3,
            'name' => 'test name 3',
            'text' => 'text text text 3',
        ],
    ]
);
```

The `test_table` table has an `id` column, which is a primary key and must be unique. A regular `insert` returns an error if you try to insert a row with an existing `id`. `insertOrIgnore` inserts rows whose IDs do not already exist. If the table has a row with ID 1 but not with IDs 2 and 3, only rows 2 and 3 are inserted; the first row is ignored.

::: info
You do not need to handle SQL injection protection yourself. The query builder uses prepared statements, which makes the queries safe. However, you still need to make data safe when outputting it from the database where necessary.
:::
