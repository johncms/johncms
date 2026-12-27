---
source: 8724d68754
description: How to exclude pages from the sitemap and add addresses of your own
---

# Sitemap

JohnCMS builds the sitemap by itself: the core adds the home page and the sections of the enabled modules, and the modules add their topics, articles, files and other pages. The result is in `public/sitemap.xml` and in the `public/sitemap-*.xml` files it refers to.

You can correct the result in the admin panel: **Settings → Sitemap** (`/admin/settings/sitemap`).

## Exclude addresses

Enter one address per line: a path or a full URL. The `*` sign stands for any characters:

| Rule               | What it excludes                                    |
| ------------------ | --------------------------------------------------- |
| `/forum/`          | Only the front page of the forum                    |
| `/forum/*`         | The front page of the forum and everything inside   |
| `/library/*.html`  | Addresses in `/library/` that end with `.html`      |

In an address without `*`, the trailing slash does not matter: `/help` and `/help/` are the same.

::: warning
Leaving a page out of the sitemap does not prevent indexing: a search engine can find the page through a link. To keep a page out of search results, it needs the `<meta name="robots" content="noindex">` tag.
:::

## Add addresses

List the pages the CMS does not know about here, such as a static `/about.html` in the `public/` directory. A full URL works too; the domain is not checked, because a site may answer at several of them.

* The added addresses go to the `sitemap-custom-1.xml` file. An address that is already in the sitemap is not written twice.
* An address from this list stays in the sitemap even if an exclusion matches it. This lets you exclude `/library/*` but keep one article.

::: warning
Do not put your own files named `sitemap-*.xml` in `public/`: the generation deletes all files with such names that it did not create.
:::

## When the changes take effect

The next time the sitemap is generated. The [scheduler](../console/scheduler.md) does it every night, and you can start it right away on the **Maintenance** page (`/admin/maintenance`) or with the command:

```bash
php system/bin/console sitemap:generate
```

## Next

* [Sitemap provider](../modules/sitemap-provider.md): how to add the pages of your module to the sitemap.
