---
source: 90c92a4b5
---

# Setup

Once JohnCMS is installed, open the admin panel.

1. **Choose System > Update smilies.**\
   This refreshes the cache of smilies, and smilies in messages start working
2. **Choose System > Language settings.**\
   Click **Update list**, then pick the default language of your site.
3. **Set up cron for the task scheduler.**\
   Add a cron job that runs once a minute:

```bash
php /path/to/project/system/bin/console schedule:run --no-interaction
```

The scheduler also works through the queue of e-mails, so without this cron job no mail is sent.

A minute after setting it up, open the home page of the admin panel: the "System" block should say the scheduler is running. Until cron is set up, the same block shows a ready crontab line with the path of your site.

Step by step: [Task scheduler (schedule)](../../console/scheduler.md) (in Russian)

::: info
Then, if you like, check and change the other settings of the system: go through the other sections of the admin panel and set them the way you need.
:::
