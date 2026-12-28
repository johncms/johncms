# Arabic glossary

Terms of the `ar` locale. Nouns stand in the singular unless the term is plural, verbs in the dictionary form. Buttons take the verbal noun: `حذف`, `حفظ`. A status takes the participle and agrees with its noun: `محذوف`. A message about a finished action takes `تم` with the verbal noun: `تم حذف الملف`. No tatweel (`ـ`) and no decorative vowel marks.

Write the Arabic punctuation `،`, `؛` and `؟`; the full stop stays `.`. Numbers are Western digits, as the translations already write them and as placeholders print them: never `٠`–`٩`. Latin text, paths, file names, placeholders and tags stay as in the source, and the browser orders them in the line: do not insert direction marks (U+200E, U+200F, U+202A–U+202E, U+2066–U+2069).

The six plural forms follow the number: `msgstr[0]` is 0, `[1]` is 1, `[2]` is 2, `[3]` a number whose last two digits are 03–10 (3, 10, 103) with the plural (`%d ملفات`), `[4]` a number whose last two digits are 11–99 (11, 99, 111) with the singular in the accusative (`%d ملفًا`), `[5]` every other number (100, 101, 102, 200) with the singular (`%d ملف`). When the source carries `%d` in both forms, forms 0, 1 and 2 keep it as well: use the singular after the digit (`%d ملف`), not the dual or `واحد`, which would repeat the number. These forms have not been reviewed by a native speaker yet.

A translation may depart from the tables when the context requires it.

## Proposed terms

These terms have not been reviewed by a native speaker. Check them against the code in their context. Only the user moves them to the settled ones, once they or a native speaker confirm them.

| English | Translation | Context |
| --- | --- | --- |
| account | حساب | |
| admin panel | لوحة الإدارة | |
| article | مقالة | the library |
| ban (noun) | حظر | the record, its reason or its term |
| ban (verb) | حظر | |
| category | الفئة | the smilies, the forum |
| clear | مسح | empty a list, a cache or a form |
| collection | مجموعة | |
| comment | تعليق | |
| consent | موافقة | |
| delete | حذف | for good |
| download (verb) | تنزيل | |
| Downloads | التنزيلات | the section of the site |
| field | حقل | |
| file | ملف | |
| folder | مجلد | |
| guest | زائر | |
| guestbook | سجل الزوار | |
| ignore list | قائمة التجاهل | |
| keywords | الكلمات الرئيسية | |
| library | المكتبة | |
| message | رسالة | private messages, the guestbook |
| nickname | الكنية | |
| only necessary | الضرورية فقط | the button of the cookie banner |
| page title | عنوان الصفحة | the `<title>` tag, not the heading on the page |
| poll | استطلاع | the forum |
| post (noun) | مشاركة | the forum, where the source also says `message` |
| reaction | تفاعل | |
| registration | تسجيل | |
| remove | إزالة | take out of a list or off the site |
| role | دور | |
| search | بحث | |
| section | قسم | |
| set | المجموعة | a set of avatars |
| settings | الإعدادات | |
| sign in | تسجيل الدخول | |
| smilies | الابتسامات | |
| staff | الفريق | |
| theme | المظهر | the look of the site |
| time | المدة | how long something took, not a time of day |
| topic | موضوع | the forum |
| upload | رفع | |
| user | مستخدم | |
| username | اسم المستخدم | |
| vote (verb) | تصويت | |

## Corrections

Use these instead of what a file may still say.

| English | Translation | Not |
| --- | --- | --- |
| karma | كارما | `الاعجاب`, which is a like |
| sign out | تسجيل الخروج | `انهاء` |
| nickname | الكنية | `اسم الشهرة` |
| clear | مسح | `تنظيف` |
| permission | صلاحية | `التراخيص`, which are licences |
| `Registered on the site` (what a visitor is doing now) | يسجّل في الموقع | `مسجل في الموقع` |
