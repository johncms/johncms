---
source: ab0ea5e4e4
---

# Working with users: examples

In the previous article, we looked at the list of [user fields](fields.md).\
Now let's look at a few examples of retrieving data.\
In all examples, **$user** gives access to all fields described in the [previous article](fields.md).

The user model has some predefined query scopes.\
For example, to retrieve approved users, call the **approved()** method. To retrieve users who are currently on the site, call **online()**.

**How does this work?**\
You can define query scopes in models.\
For example, there is a scope called by the **approved()** method.\
It is equivalent to calling **where('preg', '=', 1)**.\
This is a simple example, but there is a more complex one.\
For example, finding online users requires a time constraint.\
Instead of writing **where('lastdate', '>', (time() - 300))** every time, call the **online()** scope.\
Suppose we have 10 pages that show different online users.\
Without query scopes, we would have to write **where('lastdate', '>', (time() - 300))** on every page. If we wanted to change how long a user is considered online, we would have to change it on all 10 pages. With a scope, we only need to change it in one place, and the change applies to every page.

**Here are some examples:**

Get the 10 most recently registered and approved users, and print their IDs and logins:

```php
$users = (new \Johncms\Users\User())->approved()->orderBy('id', 'desc')->limit(10)->get();
foreach ($users as $user) {
    echo $user->id . ' - ' . $user->name . '<br>';
}
```

Get the 10 most recently online users:

```php
$users = (new \Johncms\Users\User())->online()->orderBy('lastdate', 'desc')->limit(10)->get();
foreach ($users as $user) {
    echo $user->id . ' - ' . $user->name . '<br>';
}
```

Get all moderators, administrators, and supervisors, and also print their role:

```php
$users = (new \Johncms\Users\User())->online()->where('rights', '>', 0)->orderBy('lastdate', 'desc')->get();
foreach ($users as $user) {
    echo $user->id . ' - ' . $user->name . ' -  ' . $user->rights_name . '<br>';
}
```

Get 10 male users:

```php
$users = \Johncms\Users\User::query()->where('sex', '=', \Johncms\Users\Gender::Male->value)->orderBy('id')->limit(10)->get();
foreach ($users as $user) {
    echo $user->id . ' - ' . $user->name . '<br>';
}
```

Get 10 female users:

```php
$users = \Johncms\Users\User::query()->where('sex', '=', \Johncms\Users\Gender::Female->value)->orderBy('id')->limit(10)->get();
foreach ($users as $user) {
    echo $user->id . ' - ' . $user->name . '<br>';
}
```

Get 10 users with more than 100 forum posts:

```php
$users = (new \Johncms\Users\User())->where('postforum', '>', 100)->orderBy('id')->limit(10)->get();
foreach ($users as $user) {
    echo $user->id . ' - ' . $user->name . '<br>';
}
```

Now get all users with more than 100 posts and paginate the results, showing 15 users per page. JohnCMS does not use the query builder's **paginate()** method. The `PaginationFactory` service builds the page navigation, and the query uses explicit **limit** and **offset** values:

```php
$query = \Johncms\Users\User::query()->where('postforum', '>', 100)->orderBy('id');

$pagination = $this->paginationFactory->create($query->count(), 15);

$users = $query
    ->limit($pagination->getPerPage())
    ->offset($pagination->getOffset())
    ->get();
```

Then pass `$users` and `$pagination->render()` to the template, where navigation is displayed as a regular variable: `{{ pagination }}`.

One more example. Get a list of users whose status field is not empty:

```php
$users = \Johncms\Users\User::query()->where('status', '!=', '')->orderBy('id')->get();
```

That's all. If you have any questions, ask them on the forum.
