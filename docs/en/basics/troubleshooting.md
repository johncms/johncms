---
source: b57725e988
---

# Troubleshooting

Sometimes, after moving a site to another hosting or after some changes in the code, you may run into errors. Here are the common problems and how to solve them.

### Error 500

This error has many causes, and each one has to be looked at on its own. To know where to start, turn on the output of errors.

Open **config/constants.php** and find these lines:

```php
// Debug mode
const DEBUG = false;
```

Replace false with true:

```php
const DEBUG = true;
```

The site should now show the text of the error.

If it does not, look at the error log of the server.
