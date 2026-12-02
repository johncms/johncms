# Switch from legacy mail to conversations

Fresh installations open conversations from the start. The following steps apply to upgrades.

Rehearse the switch on a copy of the database and upload files. Record the import duration and the
report, and inspect dialogs from both participant accounts before scheduling the live maintenance
window.

1. Put the site offline at the web server or load balancer. Stop workers and scheduled jobs that
   can write mail, mark it as read, or remove accounts. Back up the database and all uploads.
   Keep the backup outside the document root.
2. Run `php system/bin/console migrate`, then
   `php system/bin/console mail:import-legacy --offline`. Run the same command after an interruption
   to resume from the last committed message. Keep the legacy database and attachment directory
   frozen throughout the operation.
3. Save the report. System and spam messages are skipped. Messages referencing unknown accounts
   and self-addressed messages are skipped. Missing files leave a text message. Imported files with
   a size different from the legacy record retain the verified copy. The report counts populated
   legacy subjects, which the legacy conversation view did not display.
4. Compare visible history, unread counts, and attachments for both participants on the
   rehearsal site. A previously hidden letter stays hidden from its owner. The last formerly
   read incoming letter sets the boundary for all older incoming letters in that dialog.
5. Deny HTTP access to `/upload/mail/` and move the old `public/upload/mail/` directory
   outside the document root. Retain it with the backup. For Nginx, add
   `location ^~ /upload/mail/ { return 404; }` to the site server block. For Apache with
   mod_rewrite, add `RewriteRule ^upload/mail(?:/|$) - [R=404,L]` before the front
   controller rule in `public/.htaccess`. Apply the denial and purge cached copies on any
   CDN or object storage that also served that directory. Verify that a direct legacy URL
   returns 403 or 404 without a session. Keep the new mail disk private, without a public URL
   and with `generic_download` disabled.
6. Set `mail.chat_enabled` to `true` in `config/autoload/mail.local.php`. Verify the list, a
   profile link, notification count, two-way history, and an imported download using test
   accounts. Reopen traffic after those checks pass.

Before reopening mail writes, roll back by disabling `mail.chat_enabled` and restoring the
legacy upload directory and its web-server mapping. Keep both copies until the upgrade is accepted.
Once users can write in the new chat, reverting requires reconciling new messages and member state
before opening the old mailbox.
