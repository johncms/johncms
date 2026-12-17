---
source: c05667e453
---

# Email templates

Email templates have been supported in JohnCMS since version 9.3.

### Why use them?

They let you send well-formatted messages with the same design as your site. You can also highlight important information, unlike in plain text messages.

### How does it work?

Consider an example email:

![Example of a registration message](<../../.gitbook/assets/image (12).png>)

Emails have a base template, just like the rest of the site. It is shared by almost all pages (header/footer, marked 1 and 3 in the screenshot). The email text is the content area (marked 2), which can look different in each message.

There can be several base templates, and each message template can use any of them.

This lets you change the base template without changing all email templates. For example, you can make templates for each season and switch between them when needed. You only need to change one file; the email templates themselves stay the same.

### Where are templates stored?

Email templates are stored in the **themes** directory, just like the main site templates.

![](<../../.gitbook/assets/image (1).png>)

The base email layout is **themes/default/templates/emails/layout.twig**. Templates for specific messages are in the same **themes/default/templates/emails** directory.

Emails use Twig, like site pages, and can be overridden in the same way: copy the required file to your theme and keep its path (**themes/theme_name/templates/emails/…**). This way, you do not need to move your changes when the CMS is updated.

There is one difference from pages. An email is read outside the site, in an email client, so it is rendered in its own environment: it has no visitor data, CSRF token, or compiled styles. The styles are written directly in the email layout. All URLs in an email are absolute: `asset()` returns a full URL, and `home_url()` and `copyright()` return the site address and name.

The email language is the recipient's language. It is passed to the template in the `locale` variable and does not depend on the language of the sender.

### Plain text version

Spam filters treat an email that contains only HTML as a bulk mailing, and text-only email clients cannot display it. Each email is therefore sent in two versions. You should write the text version yourself next to the email template, with the same name and the **.txt.twig** extension:

```
themes/default/templates/emails/registration.twig      HTML version
themes/default/templates/emails/registration.txt.twig  plain text version
```

Text templates work the same way and inherit their own layout, **themes/default/templates/emails/layout.txt.twig**. They have no markup, and links must be written in full because that is the only way to follow them in plain text. Escaping is disabled automatically in these templates, so an address containing `&` is included as is.

The text version uses the same strings as the HTML version, so it does not need separate translations. If a string contains markup, remove it with the `striptags` filter:

```twig
{{ __('You have successfully registered on the <a href="%s">%s</a> website', home_url(), copyright())|striptags }}
```

If there is no text template, the text is generated from the HTML automatically. The result is noticeably worse because links are lost, so write a text version for messages that contain a button or a link.
