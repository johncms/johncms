---
source: 25a5b5786e
description: How forms ask for a verification code and how to choose a CAPTCHA for the site
---

# CAPTCHA

A guestbook, registration, a feedback form, or a login after several failed attempts: any form open to unauthenticated visitors will eventually be filled in by a script. One object stands between the form and that check: `Johncms\Captcha\CaptchaManager`.

The CAPTCHA used by the site is a setting, not code. Whether it is an image drawn by the CMS, hCaptcha, Yandex SmartCaptcha, Google reCAPTCHA v3, or a provider supplied by a third-party module, the form is written the same way.

## The main rule

**Ask `CaptchaManager`, not a specific CAPTCHA.**

Do not create `Mobicms\Captcha\Image` in a controller, read a code from the session by hand, or write `name="code"` in a form. Each of these ties the form to one CAPTCHA. If the site switches to SmartCaptcha, the form will silently stop checking anything.

::: info
This is the same approach as for the [file storage](storage.md) and [HTML sanitizer](html-sanitizer.md): the caller says **what** it needs, while the configuration and implementation decide how it is done.
:::

## Included providers

| Key | Description |
|------|---------|
| `image` | An image with a code drawn by the CMS. Requires nothing and works offline |
| `hcaptcha` | An “I am not a robot” checkbox, with a puzzle for suspicious visitors |
| `smartcaptcha` | Yandex SmartCaptcha. Its keys are called the client key and server key |
| `recaptcha_v3` | Google reCAPTCHA v3: the visitor sees nothing, and the service returns a score |

None of the three services needs an extra package: each uses a token, one HTTP request, and a `<script>` tag. Enter keys in the admin panel to enable them.

::: warning
reCAPTCHA v3 shows the visitor nothing and gives them no chance to prove they are human: a visitor whose score is below the threshold is simply rejected. It also loads Google scripts on every page with a form. This affects visitors as well as spam. For a visible checkbox, use hCaptcha or SmartCaptcha.
:::

## Configuration

Admin panel: **System → CAPTCHA** (`/admin/settings/captcha`). The page lists every provider in the system, each with its own fields. The switch to the left of a name selects the provider shown in forms.

Settings are saved in `config/autoload/captcha.local.php`, the part of the configuration that is not stored in the repository. Service keys belong there, next to the database password. Default values are in `captcha.global.php`.

```php
return [
    'captcha' => [
        'default'   => 'smartcaptcha',
        'providers' => [
            'smartcaptcha' => [
                'options' => [
                    'site_key'   => '...',
                    'secret_key' => '...',
                ],
            ],
        ],
    ],
];
```

**A provider without keys is not shown to visitors.** If the selected service is not configured or is not registered at all (for example, its module was removed or the config has a typo), forms fall back to the built-in image. A CAPTCHA that cannot work must not silently turn into no CAPTCHA.

## CAPTCHA in your form

### 1. Controller: request a challenge

```php
use Johncms\Captcha\CaptchaManager;

final readonly class FeedbackController
{
    private const CAPTCHA_SCOPE = 'feedback';

    public function __construct(private CaptchaManager $captcha)
    {
    }

    public function form(): ViewResponse
    {
        return new ViewResponse('@feedback/public/form.twig', [
            'captcha' => $this->captcha->challenge(self::CAPTCHA_SCOPE),
        ]);
    }
}
```

`challenge()` returns a `CaptchaChallenge`, which contains everything the template needs: the widget template name, field name, and its parameters (image, public key). The form does not need to know what these contain; that depends on the selected provider.

If the CAPTCHA is needed only for some visitors, such as guests, pass `null` otherwise and check for it in the template:

```php
'captcha' => $this->currentUser->isValid() ? null : $this->captcha->challenge(self::CAPTCHA_SCOPE),
```

### 2. Template: one component

```twig
{% if captcha %}
    {% include '@theme/components/captcha.twig' with {captcha: captcha, errors: errors.code|default([])} only %}
{% endif %}
```

The component includes the template for the selected widget. Do not write your own markup for `<img src="...">` or the input field.

### 3. Read the response: use the provider's field name

Each CAPTCHA has its own field name: `code` for the built-in one, `g-recaptcha-response` for reCAPTCHA, and `smart-token` for SmartCaptcha. Do not write the name by hand:

```php
$formData = [
    'message' => $request->body('message', ''),
    'code'    => $request->body($this->captcha->fieldName(), ''),
];
```

The array key (`code`) is yours and is used to return the error message. Read the request field with `fieldName()`.

### 4. Validation rule

```php
use Johncms\Validator\Rules\Captcha;

$rules['code'] = [new Captcha(scope: self::CAPTCHA_SCOPE)];
```

The rule calls the active provider. See [validation rules](validation/rules.md) for details.

## Scopes

A scope is the name of the form protected by the CAPTCHA: `login`, `registration`, `guestbook`, or `contacts`. It prevents two forms opened in separate tabs from overwriting each other's answers. Previously, all forms stored the code under one session key, so opening the registration form broke the check on the login page.

The rule is simple: **the scope used to issue a challenge and the scope used to check it must match.** Keep it as a constant in the form it belongs to instead of writing the string in two places.

## A response can be used once

Checking a response **consumes** it: the same image cannot be answered twice, and an intercepted form submission cannot be repeated. Therefore, **issue a challenge after validation**, so a form displayed again because of an error gets a new one:

```php
$errors = $result->getErrors();

// ...only now, when rendering the form:
'captcha' => $this->captcha->challenge(self::CAPTCHA_SCOPE),
```

There is no need to clear anything from the session after checking.

## Why the check failed

The provider returns a `CaptchaResult` with a reason, not just “yes” or “no”, so the visitor sees different messages:

| Reason | When |
|---------|-------|
| `Missing` | Nothing was submitted |
| `Mismatch` | The response is incorrect |
| `Expired` | The challenge is stale: the session changed, or the token was already used or expired |
| `LowScore` | The service considered the visitor a bot without asking them to solve anything (reCAPTCHA v3) |
| `Unavailable` | The service did not respond or rejected the request |
| `NotConfigured` | The provider has no keys |

These reasons matter: an unavailable service is not the visitor's fault, and the log should reflect that too.

## Next

* [Custom CAPTCHA provider](../modules/captcha-provider.md) — how to add another CAPTCHA from a module.
