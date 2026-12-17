---
source: b49ea25eec
description: How to add another captcha without changing the core
---

# Your own captcha provider

A module can add its own captcha, such as Cloudflare Turnstile, a hosting provider's captcha, or a simple question and answer. You do not need to change the core: the provider appears in forms and on the settings page in the administration area automatically.

How to use captcha in forms is described in [Captcha](../basics/captcha.md).

## Typical case: an external service

All external services work in the same way: a widget renders itself using a public key, puts a token in a form field, and a request to an endpoint checks whether the token is valid. `AbstractRemoteCaptchaProvider` already implements this, so a provider supplies the URL, field names, and response parsing:

```php
namespace Vasya\Turnstile\Infrastructure\Captcha;

use Johncms\Captcha\CaptchaFailure;
use Johncms\Captcha\CaptchaResult;
use Johncms\Captcha\Providers\AbstractRemoteCaptchaProvider;

final class TurnstileProvider extends AbstractRemoteCaptchaProvider
{
    public function key(): string
    {
        // The key is used in configuration. Do not rename it: a site that has it
        // in captcha.local.php would silently get a different captcha after a rename.
        return 'turnstile';
    }

    public function label(): string
    {
        return 'Cloudflare Turnstile';
    }

    public function fieldName(): string
    {
        // The field that the widget uses to send the token.
        return 'cf-turnstile-response';
    }

    protected function verifyUrl(): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    }

    protected function template(): string
    {
        return '@turnstile/public/widget.twig';
    }

    protected function verifyPayload(string $answer, string $secret, ?string $clientIp): array
    {
        $payload = ['secret' => $secret, 'response' => $answer];

        if ($clientIp !== null) {
            $payload['remoteip'] = $clientIp;
        }

        return $payload;
    }

    protected function judge(array $response): CaptchaResult
    {
        if (($response['success'] ?? false) === true) {
            return CaptchaResult::passed();
        }

        // The service's error codes are written for its administrator, so log them
        // and show the visitor a clear message.
        $this->logRefusal($response);

        return CaptchaResult::failed(CaptchaFailure::Mismatch);
    }
}
```

The base class already sends an HTTP request with a timeout, treats service unavailability as `CaptchaFailure::Unavailable`, refuses to verify anything without keys, and declares two settings fields: a public key and a secret key. If the service calls them something else, override `siteKeyLabel()` and `secretKeyLabel()`.

### Widget template

Place it in the module's templates, in its namespace:

```twig
{#
    @var captcha \Johncms\Captcha\CaptchaChallenge
    @var errors  array
#}
<div class="form-group">
    <div class="cf-turnstile" data-sitekey="{{ captcha.params.site_key }}"></div>
    {% include '@theme/components/field-errors.twig' with {errors: errors} only %}
</div>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
```

### Registration

The core adds the `johncms.captcha_provider` tag to everything that implements `CaptchaProviderInterface`, so no separate registration is needed if the service is declared with `autoconfigure()`:

```php
$services->set(TurnstileProvider::class)->autowire()->autoconfigure();
```

If you do not use autoconfigure, specify the tag explicitly:

```php
$services->set(TurnstileProvider::class)->tag('johncms.captcha_provider');
```

The provider then appears in the list at `/admin/settings/captcha`, with its settings fields and a warning until keys are entered.

## Your own settings

The provider describes any settings it needs to ask the administrator for. The settings page is rendered from this description; the provider does not need its own template:

```php
use Johncms\Captcha\CaptchaSettingField;
use Johncms\Captcha\CaptchaSettingType;

protected function extraSettingsFields(): array
{
    return [
        new CaptchaSettingField(
            key: 'theme',
            type: CaptchaSettingType::Select,
            label: d__('turnstile', 'Widget appearance'),
            default: 'auto',
            options: ['auto' => 'Auto', 'light' => 'Light', 'dark' => 'Dark'],
        ),
    ];
}
```

Field types: `Text`, `Password`, `Number`, `Checkbox`, `Select`. Read the value where it is needed:

```php
$theme = $this->options()->string('theme', 'auto');
```

::: warning
Declare secrets as `Password` fields. Such a field is never sent back to the browser; the page only shows that a value has been saved. An empty field on save means “keep the current value,” not “clear it.”
:::

## Non-standard case

If the captcha is not based on “a token and a verification request,” for example, it uses an image of your own, question and answer, or an internal list, implement `CaptchaProviderInterface` directly. The contract deliberately describes only two things: what to show the form and what to make of the submitted answer.

```php
public function challenge(string $scope): CaptchaChallenge;

public function verify(string $answer, string $scope, ?string $clientIp = null): CaptchaResult;
```

`$scope` is the form name. If the captcha remembers something between display and verification, as the built-in captcha does with its code in the session, store it under a key that includes the scope. Otherwise, two forms opened in separate tabs will overwrite each other's answers.

## What the provider does not receive

**`Request`.** HTTP types do not leave the HTTP layer, and the provider is an adapter to an external API. If the service needs the visitor's address, it is passed as the third argument to `verify()`.

**The decision about whether to show the captcha.** The form makes this decision. The provider answers two questions and does not control the flow or access.

## Reasons for failure

Return the reason that matches the case. It determines both the message shown to the visitor and how the failure appears in the log:

| Reason | When |
|---------|-------|
| `Missing` | No answer was submitted |
| `Mismatch` | The answer is incorrect |
| `Expired` | The challenge has expired or has already been answered |
| `LowScore` | The service identified the visitor as a bot without giving them a challenge |
| `Unavailable` | The service is unavailable or refused the request |
| `NotConfigured` | Required keys are missing |

`Unavailable` is a distinct reason for a purpose: showing “The verification code is incorrect” when the service has failed would send the visitor to retry answers they never received.
