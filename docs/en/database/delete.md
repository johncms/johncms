---
source: 40f283734a
---

# Deleting records (delete)

The query builder can also delete data from database tables. As with other database operations, first get a database connection object.

```php
$connection = \Illuminate\Database\Capsule\Manager::connection();
```

The examples below use the `test_table` table. See its structure in [Inserting records (insert)](insert.md).

Delete all records from the table as follows:

```php
$connection->table('test_table')->delete();
```

This code deletes all records from `test_table`. Note that this does not change the auto-increment value, so IDs continue from where they left off rather than starting from zero.

You can also delete a record with a specific ID, if the table has an `id` column. Pass the ID of the row to delete to the `delete()` method.

```php
$connection->table('test_table')->delete(10);
```

The builder supports additional conditions for deletion. This example deletes all records with an ID less than 15:

```php
$connection->table('test_table')->where('id', '<', 15)->delete();
```

This example deletes all records with the name `test`:

```php
$connection->table('test_table')->where('name', '=', 'test')->delete();
```

To empty a table and reset the auto-increment value, use `truncate()`:

```php
$connection->table('test_table')->truncate();
```
