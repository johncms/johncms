---
source: 9f48a6ae3f
---

# Running database queries

JohnCMS currently provides several ways to run database queries.

## **PDO**

Many developers know this option; it has been used since JohnCMS 7.0. Here are some details about using it. To get a PDO object, write:

```php
$db = di(PDO::class);
```

You can then run queries through **$db**. This example gets records from the `users` table:

```php
$db = di(PDO::class);
$req = $db->query('SELECT * FROM `users`');
while ($row = $req->fetch()) {
    echo $row['name'] .'
';
}
```

This example prints the names of users in the `users` table.

::: danger
**Note**\
When using this option, you are responsible for query security.
:::

## **Query builder**

JohnCMS uses the [illuminate/database](https://github.com/illuminate/database) library for database access. It provides the query builder and ORM. Here are some basic examples of using the library in JohnCMS.

To run queries, first get the current database connection object:

```php
$connection = \Illuminate\Database\Capsule\Manager::connection();
```

Now run the same query as in the PDO example above:

```php
$users = $connection->table('users')->get();
foreach ($users as $user) {
    echo $user->name . '<br>';
}
```

As in the previous example, this prints the names of users in the `users` table. The `get` method returns an **Illuminate\Support\Collection** containing the results. Each result is an instance of the PHP **StdClass** class. Access each column value as an object property. Here is how to get one row from the table:

```php
$user = $connection->table('users')->where('name', 'admin')->first();
echo $user->name;
```

This query returns the user whose **name** field is `admin`.

To display records in pages of five items, do not use the query builder's `paginate` method in JohnCMS. The `PaginationFactory` service builds pagination, and the query receives explicit **limit** and **offset** values.

```php
// In the controller
$total = $connection->table('users')->count();
$pagination = $this->paginationFactory->create($total, 5);

$users = $connection->table('users')
    ->limit($pagination->getPerPage())
    ->offset($pagination->getOffset())
    ->get();

return new ViewResponse('@partners/public/index.twig', [
    'users'      => $users,
    'pagination' => $pagination->render(),
]);
```

The `render()` method returns ready-to-use pagination markup, and page URLs are built from the current URL. The template prints it like a regular variable:

```twig
{{ pagination }}
```

The pagination template is at **themes/default/templates/components/pagination.twig**.

### **Selecting only the required columns**

Sometimes you need to select only specific columns from a database table:

```php
$user = $connection->table('users')->select(['name', 'id'])->get();
foreach ($user as $item) {
    echo $item->id . ' - ' . $item->name;
}
```

Use the `select()` method to select specific columns. It accepts column names as an array or as separate arguments, for example **select('name', 'id')**.

### **Sorting query results**

You may need to sort query results by a column:

```php
$user = $connection->table('users')
    ->select('name', 'id')
    ->orderBy('id')
    ->orderByDesc('name')
    ->get();
foreach ($user as $item) {
    echo $item->id . ' - ' . $item->name;
}
```

This sorts the results by **id** and **name**. The second argument to `orderBy` sets the sort direction, **asc** or **desc**. The default is **asc**. `orderByDesc` is equivalent to `orderBy('id', 'desc')`. You can sort by several columns. The example above runs this query:

```sql
select `name`, `id` from `users` order by `id` asc, `name` desc
```

This covers the general principles of building queries. For more details about the query builder, see [the documentation](https://laravel.com/docs/7.x/queries) or its Russian version [here](https://laravel.su/docs/5.4/queries).

Use the **$connection** object to run queries, not **DB::**. Otherwise, the features described in those links work in JohnCMS too.
