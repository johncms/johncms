---
description: How to install JohnCMS 10.0 on your hosting — PHP and MySQL requirements, unpacking the archive, setting the site root and running the installer.
source: 71c2446bf0
---

# Installing JohnCMS 10.0: requirements and steps

Installing 9.9? It has [its own instructions](https://johncms.com/docs/9.9/nachalo-raboty/ustanovka-i-sistemnye-trebovaniya) (in Russian).

### Requirements

To run JohnCMS, your hosting needs the following software:

* Apache or nginx web server
* PHP 8.4.1 or later
* MySQL 5.7 or later, or MariaDB 10.2 or later
* The built-in [MySQL Native Driver (mysqlnd)](https://www.php.net/manual/en/book.mysqlnd.php) to work with MySQL

The following PHP extensions are required:

* dom
* gd
* libxml
* mbstring
* pdo
* simplexml
* zip

The imagick extension is optional. When it is installed, JohnCMS processes pictures with it instead of gd.

### Installation

* Download the archive from the [downloads](https://johncms.com/downloads/)
* Unpack it into the folder of your site on the hosting (usually a folder named after your site, or public\_html)
* **Set the root directory (document root) of the site** to the `public` folder inside the unpacked archive. For example, if the archive is unpacked into `/var/www/mysite`, the root of the site is `/var/www/mysite/public`
* Make sure the `data`, `public/upload`, `public` and `config/autoload` folders are writable
* Open **your.site/install**
* Follow the instructions of the installer

::: warning
**The root of the site must be the `public` folder, not the folder of the unpacked archive.** Only it is reachable over HTTP, so the code, the settings and the database passwords stay out of reach of a browser.

In the control panel of your hosting the field is usually called "Root directory" or "Document root". In nginx it is the `root` directive, in Apache `DocumentRoot`.
:::

::: info
If the root directory cannot be changed on your hosting, on **Apache** the `.htaccess` file at the root of the archive does the job: it sends the requests to `public/` and closes access to the code. nginx has no such fallback, so changing the root is a must there.
:::

::: info
Give a real e-mail address during the installation: it is used to send e-mail.
:::

::: danger
**Delete the public/install folder once the installation is done**
:::
