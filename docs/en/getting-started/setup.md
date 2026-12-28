---
source: c3da3ce3e8
---

# Setup

Once JohnCMS is installed, open the admin panel.

1. **Choose System > Language settings.**\
   Click **Update list**, then pick the default language of your site.
2. **Set up cron for the task scheduler.**\
   Add a cron job that runs once a minute:

```bash
php /path/to/project/system/bin/console schedule:run --no-interaction
```

The scheduler also works through the queue of e-mails, so without this cron job no mail is sent.

A minute after setting it up, open the home page of the admin panel: the "System" block should say the scheduler is running. Until cron is set up, the same block shows a ready crontab line with the path of your site.

Step by step: [Task scheduler (schedule)](../console/scheduler.md)

## Smilies

Smilies are managed in **System > Smilies**. They are sorted into categories: a category can be named in every language of the site, hidden, moved up or down, or kept for the staff only.

* **Adding.** Open a category and upload GIF, PNG, JPG or WebP pictures, several at once if you like. A picture can be up to 300×300 pixels and 512 KB; animation is kept. The code is made of the file name: `cat.gif` becomes `:cat:`. If the code is taken, a number is added to it.
* **Changing a code.** Click the code under the picture. The former code stays as an additional one, so nothing breaks in the messages already written, the reactions and the sets of the members.
* **Hiding or deleting.** A hidden smiley is not offered in the editor, but the messages already written still show it. After a smiley is deleted they show its code instead of the picture. Neither changes the text of the messages.

The folders of `public/assets/emoticons`, where smilies used to be taken from, are moved to this section by `system:update` once. Pictures added to a moved folder later do not appear on the site: upload them in the admin panel.

## Site icon

The icon is shown in browser tabs, in search results and on the home screen of a phone when a visitor adds the site there. Until you upload your own, the icon of the theme is used. Replace it in **Settings**:

* **Site icon**: a square PNG, JPEG or WebP picture of at least 512×512 pixels. JohnCMS makes the other sizes itself. A transparent background turns white on a phone.
* **The icon as SVG**: an optional addition. Yandex recommends this format; Google does not support it, so the main picture is needed either way. Scripts, animations and links to other sites are removed from the file.
* **Short name**: the caption under the icon on a home screen, best up to 12 characters.

The **picture for link previews** is uploaded there too: messengers and social networks show it with a link to a page that has no picture of its own. The best size is 1200×630 pixels. Without it, the logo is shown.

Search engines do not update the icon at once: it may take from several days to several weeks. On a phone that already has the site on its home screen, you may need to add it again.

::: info
The setting does not change `public/favicon.ico`. Pages link to the uploaded icon, but some programs request that address directly; replace the file by hand if you want to.
:::

## Avatars

A member can upload an avatar or choose a ready-made one. Ready-made avatars come in sets, managed in the **Avatars** section:

* a set can be created, renamed, hidden, moved in the list or deleted;
* a set can be named in every language of the site. Only the default language is required: it is also shown to those whose language has no name;
* several JPG, PNG, GIF or WebP pictures can be uploaded to a set at once. They are cropped to a square; the best size is 400×400 pixels or larger;
* the chosen pictures can be moved to another set or deleted.

The sets that come with JohnCMS are added once, so a deleted set does not return after an update. Members keep the avatars they have already chosen. When there is nothing to show, the catalogue is not offered to members.

::: info
Then, if you like, check and change the other settings of the system: go through the other sections of the admin panel and set them the way you need.
:::
