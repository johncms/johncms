# Upgrade from the 9.x mailbox to conversations

Personal messages are conversations; the incoming and outgoing letters of 9.x are imported into
them once, during the upgrade. Fresh installations have nothing to import.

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
6. Open the updated site to test accounts first. Verify the list of conversations, a profile
   link, the notification count, two-way history, and an imported download. Reopen traffic after
   those checks pass.

The mail has no contacts any more: whom a user talks to is the list of their conversations.
`migrate` deletes the contacts of 9.x and keeps only the blacklist in `cms_contact`; the letters
behind those contacts become conversations through the import. The setting "only my contacts"
now lets write first only those the user already has a conversation with, and the "only friends"
value of 9.x means the same. A contact added by the profile button without a single letter is
not carried over: such a person has to be written to first.

New attachments keep the name they were sent with. The kinds of files that can be attached are
listed in `mail.attachment_extensions`; programs (exe, msi, apk, jar, ...) are no longer among the
defaults. Add them back there if your community relies on them. Imported attachments are not
affected.

To roll back, restore the database backup and the legacy upload directory with its web-server
mapping, and run the previous release. Keep both copies until the upgrade is accepted: once users
write in the conversations, going back loses what they wrote after the upgrade.
