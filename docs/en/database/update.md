---
source: ff9736d81c
---

# Updating records (update)

In addition to inserting and selecting data, the query builder can update table data. As with other database operations, first get a database connection object.

```php
$connection = \Illuminate\Database\Capsule\Manager::connection();
```

The examples below also use the `test_table` table. See its structure in the previous article, [Inserting records (insert)](insert.md).

## Updating a database row

Here is an example of updating a record in the database. Like `insert`, the `update` method takes pairs of **column name => value**.

```php
$connection->table('test_table')
    ->where('id', '=', 1)
    ->update(
        [
            'name' => 'test name 1',
            'text' => 'text text text 1',
        ]
    );
```

This example updates the row with ID 1 in `test_table` and sets the column values passed to `update`. Note the call to `where`, which sets the selection condition. You can call `where` several times to specify exactly which records to update.

## Update or insert

Often, you need to update a record if it exists in the database, or insert it if it does not. This is usually done manually: check whether the record exists, then call the insert or update method. This is not always convenient and requires more code.

The query builder simplifies this operation. It does the same work, but you do not have to write the select, check, and insert or update steps yourself.

For example:

```php
$connection->table('test_table')
    ->updateOrInsert(
        [
            'name' => 'test',
        ],
        [
            'text' => 'text text text 1',
        ]
    );
```

This searches for a row whose **name** field contains `test`. If the record exists, its **text** field is updated. If no such row is found, a new one is inserted with both values.

In summary, `updateOrInsert` takes two arrays. The first array contains the conditions used to find the record; the second contains the values to set. If the record does not exist, a new record is inserted with values from both arrays.

::: info
You do not need to handle SQL injection protection yourself. The query builder uses prepared statements, which makes the queries safe. However, you still need to make data safe when outputting it from the database where necessary.
:::
