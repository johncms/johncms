---
source: f4d18b1631
---

# User fields (properties)

JohnCMS uses the **`\Johncms\Users\User()`** class to work with users.\
Users have various properties (fields).

## Main user properties

The main user properties in the `users` table:

| Field name | Description |
|---|---|
| `name` | User login |
| `name_lat` | Login in lowercase Latin letters |
| `password` | User password hash |
| `rights` | User permissions: **0** regular user; **3** forum moderator; **4** downloads moderator; **5** library moderator; **6** super moderator; **7** administrator; **9** supervisor |
| `failed_login` | Number of failed login attempts |
| `imname` | Name |
| `sex` | User gender: **m** male, **f** female, empty if unspecified. The `Johncms\Users\Gender` enum lists genders; the model's `gender` property returns its value or `null` |
| `komm` | Number of comments |
| `postforum` | Number of forum posts |
| `postguest` | Number of guestbook posts |
| `yearofbirth` | Year of birth |
| `datereg` | Registration date (timestamp) |
| `registered_via` | Where the account came from: `form` - the registration form, `oauth:<service>` - an external service (`oauth:github`), `install` - the installer, `api` or `api:<client>` - an API; a module may record a source of its own. `null` - unknown. Built with `Johncms\Users\RegistrationSource` |
| `lastdate` | Date of last visit (timestamp) |
| `mail` | Email address |
| `icq` | ICQ (obsolete) |
| `skype` | Skype (obsolete) |
| `jabber` | Jabber (obsolete) |
| `telegram` | Telegram username, without the @ |
| `whatsapp` | WhatsApp username without the @, or the number with the country code, digits only |
| `www` | User website |
| `about` | About the user |
| `live` | City and country of residence |
| `mibile` | Phone number |
| `status` | User status |
| `ip` | IP address. Stored in the table in converted form (`ip2long`). When you read or write data through `\Johncms\Users\User()`, conversion is automatic and the address is in its usual format. |
| `ip_via_proxy` | IP address behind a proxy, if it could be detected. Stored in the table in converted form (`ip2long`). When you read or write data through `\Johncms\Users\User()`, conversion is automatic and the address is in its usual format. |
| `browser` | User-Agent. When using the `\Johncms\Users\User()` model, the value is safe for output and needs no additional escaping. |
| `preg` | Flag for an approved user. The model returns a **boolean** (`true`/`false`); the table stores 0 or 1. |
| `regadm` | Login of the administrator who approved the user's registration |
| `mailvis` | Whether the email address is shown in the profile. The model returns a **boolean** (`true`/`false`); the table stores 0 or 1. |
| `dayb` | Day of birth |
| `monthb` | Month of birth |
| `sestime` | Time of the user's current activity (session activity time) |
| `total_on_site` | Time spent on the site (obsolete and unused) |
| `lastpost` | Time of the last post (timestamp) |
| `rest_code` | Password recovery code |
| `rest_time` | Password recovery time |
| `movings` | Number of page views in the current session |
| `place` | User location |
| `set_user` | User settings. Read from the model as a `Johncms\System\Users\UserConfig` object; when written through the model, an array is converted automatically. Stored in serialized form. Object fields: `directUrl` (direct links), `fieldHeight` (input field height), `kmess` (items per page), `lng` (selected language), `timeshift` (time offset), `youtube` (YouTube player). |
| `set_forum` | Forum settings array. May be empty if the user has not saved settings. |
| `set_mail` | Mail settings array. May be empty if the user has not saved settings. |
| `karma_plus` | Number of positive karma votes |
| `karma_minus` | Number of negative karma votes |
| `karma_time` | Time of the karma vote |
| `karma_off` | Whether karma is disabled. The model returns a **boolean** (`true`/`false`); the table stores 0 or 1. |
| `comm_count` | Number of comments |
| `comm_old` | Obsolete, unused |
| `smileys` | User's selected emoticons. An array that may be empty if the user has not selected any. |
| `notification_settings` | Notification settings. An array of notification settings. |

\
In addition to the main fields, the **`\Johncms\Users\User()`** model returns computed properties.

## **Additional properties**

List of additional user properties:

| Field name | Description |
|---|---|
| `is_online` | Whether the user is online (**true/false**) |
| `rights_name` | Name of the current user's permissions (empty for regular users) |
| `profile_url` | Link to the user's profile page |
| `search_ip_url` | Link to the IP search page |
| `whois_ip_url` | Link to IP WHOIS information |
| `search_ip_via_proxy_url` | Link to search for the IP behind a proxy |
| `whois_ip_via_proxy_url` | Link to WHOIS information for the IP behind a proxy |
| `ban` | Array of active bans for the user |
| `is_valid` | Used for the current user. **true** if the user is authenticated and approved; **false** if the user is unauthenticated or not approved. |
| `is_birthday` | **true** if it is the user's birthday; **false** otherwise. |
| `birthday_date` | The date of birth is stored in separate fields in the `users` table; this property combines them into one string. |
| `display_place` | User location for display. Contains HTML code for a link to a page. |
| `formatted_about` | Processed “About” field. BBCode is converted to HTML. |
| `website` | Processed “Website” field. BBCode is converted to HTML. |
| `last_visit` | Last visit date in human-readable form. This property is empty if the user is currently online. |
| `photo` | User photo. An empty array if there is no photo; otherwise an array of photo links: `photo` is the large image and `photo_preview` is the small preview. |
