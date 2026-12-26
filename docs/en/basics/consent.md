---
source: 97b74ddf40
description: How to display consents in forms and log their acceptance
---

# Consents (Consent)

The `consent` module is a shared consent system for checkboxes such as “I accept the site rules.” A form must display them, check them on submission, and record that the user accepted them.

An administrator creates consent texts in the admin panel (**Consents**). Modules do not store them or know how many are configured. A module only declares a **context** — the name of its form — and asks the service what to display.

By default, consents are connected to the registration form (context `register`) and feedback form (context `contacts`).

## How it works

1. An administrator creates a consent with a context, language, title (with links if needed), text, version, and “required” and “active” flags.
2. The form controller asks `ConsentService` for consents for its context.
3. The form template displays a checkbox for each consent, named `consent_{id}`.
4. On form submission, the validator checks required consents.
5. After the data is saved successfully, each checked consent is recorded in the log (`consent_log`) with its version, user ID, and IP address.

Consents are selected for the current interface language. If there are none for that language, consents in the site's default language are used.

## ConsentService

The only entry point for other modules is `Johncms\Modules\Consent\Application\Services\ConsentService`. Inject it through the constructor.

| Method | Purpose |
| --- | --- |
| `getFormConsents(string $context): list<FormConsentDTO>` | Active consents for the context, prepared for display in a form |
| `getActiveConsents(string $context): Collection<Consent>` | The same as models, if the full consent text is needed |
| `getConsent(int $id): ?Consent` | Consent by ID |
| `logAcceptance(int $consentId, ?int $userId, string $ipAddress, ?string $version = null): ConsentLog` | Record acceptance in the log |

### FormConsentDTO

```php
final readonly class FormConsentDTO
{
    public int $id;
    public string $titleHtml; // sanitized HTML, displayed as is
    public ?string $url;      // link to the consent text page or null
    public bool $isRequired;
    public string $version;
}
```

`titleHtml` is already sanitized by the [sanitizer](html-sanitizer.md) with the `HtmlPolicy::Inline` policy. Only inline tags remain (`a`, `b`, `strong`, `i`, `em`, `u`, `br`); block elements and unsafe markup are removed. Print it as markup in the template, without escaping.

`url` is set only when the consent has text and its title has no links of its own. If the administrator added links to the title, do not wrap the title in another link.

## Connecting a form

### 1. Choose a context

A context is any string identifying your form, such as `feedback` or `my_module_order`. The admin panel's context field accepts free text and provides suggestions, so enter your own code manually. It works without changes to the `consent` module.

It is convenient to store the context as a controller constant:

```php
private const CONSENT_CONTEXT = 'my_module_order';
```

### 2. Get consents in the controller

```php
use Johncms\Http\Environment;
use Johncms\Http\Request;
use Johncms\Modules\Consent\Application\Services\ConsentService;
use Johncms\Users\User;
use Johncms\Validator\Rules\Identical;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;

final class OrderController
{
    private const CONSENT_CONTEXT = 'my_module_order';

    public function __construct(
        private ConsentService $consentService,
        private Environment $env,
        private User $user,
        private ValidatorInterface $validator,
        // ...
    ) {
    }

    public function __invoke(Request $request): string
    {
        $consents = $this->consentService->getFormConsents(self::CONSENT_CONTEXT);

        $fields = [
            'comment' => $request->body('comment'),
        ];

        // Add checkbox values to the common form fields array
        foreach ($consents as $consent) {
            $fields['consent_' . $consent->id] = $request->body('consent_' . $consent->id);
        }

        $errors = [];
        // ...
    }
}
```

### 3. Check required consents

A required consent is accepted only if its checkbox is checked, that is, the value `1` was submitted. Check it with the `Identical` validator:

```php
$rules = [
    'comment' => [new StringLength(min: 1, max: 5000)],
];

foreach ($consents as $consent) {
    if ($consent->isRequired) {
        $rules['consent_' . $consent->id] = [
            new Identical(token: '1', message: __('You must accept the consent to continue')),
        ];
    }
}

$result = $this->validator->validate($fields, $rules);
```

The message is specified on the rule itself, so other form fields do not receive it.

Optional consents are not validated; the user can leave them unchecked.

### 4. Record acceptance in the log

Fill the log **after** the main form data has been saved successfully. Record only consents that were actually checked. Take the version from the DTO so the log preserves the version the user saw when submitting the form.

```php
if ($result->isValid()) {
    $order = $this->createOrder->execute($dto);

    $ip = (string) $this->env->getIp(false);
    foreach ($consents as $consent) {
        if ($fields['consent_' . $consent->id] === '1') {
            $this->consentService->logAcceptance(
                $consent->id,
                $this->user->isValid() ? $this->user->id : null,
                $ip,
                $consent->version
            );
        }
    }
}
```

For guest forms, pass `null` instead of a user ID.

### 5. Display the checkboxes in the template

The ready-made `@theme/components/consent-checkbox.twig` component displays the title, a link to the consent text, the required asterisk, and a validation error. You do not need to write your own markup:

```twig
{#
    @var consents list<\Johncms\Modules\Consent\Application\DTO\FormConsentDTO>
    @var fields   array
    @var errors   array
#}
{% for consent in consents %}
    {% set consent_field = 'consent_' ~ consent.id %}
    {% include '@theme/components/consent-checkbox.twig' with {
        consent: consent,
        field: consent_field,
        checked: fields[consent_field]|default(null) == '1',
        errors: errors[consent_field]|default([])
    } only %}
{% endfor %}
```

Pass `consents` from the controller to the template:

```php
return new ViewResponse('@my-module/public/order.twig', [
    'consents' => $consents,
    'fields'   => $fields,
    'errors'   => $errors,
]);
```

## Consent text page

If a consent has text, it is available at `/consent/{id}` — this is the page linked from the checkbox. You do not need to create a route in your module.

Consents without text are simply a title with its own links. Use them when the rules have already been published on a separate site page.

## Table structure

`consents` contains the consents:

| Field | Description |
| --- | --- |
| `context` | Form code where the consent is displayed |
| `language` | Consent language code |
| `title` | Title next to the checkbox; inline HTML is allowed |
| `text` | Full text shown at `/consent/{id}` |
| `version` | Consent version, recorded on acceptance |
| `is_required` | Whether acceptance is required to submit the form |
| `is_active` | Whether the consent is displayed in the form |

`consent_log` is the acceptance log: `user_id`, `consent_id`, `version`, `ip_address`, and `accepted_at`. View it in the admin panel under **Consents → Log**.

## Cookie banner

The module also handles the cookie banner. Configure it separately in the admin panel (**Cookie banner**): enable it and set the text and version for each language. Modules do not need to connect anything in code; the banner is displayed automatically.

By default, the banner has a single “Accept” button. The **Show the “Only necessary” button** switch lets a visitor refuse all other cookies and adds a “Cookie settings” link to the footer of the site, where the choice can be changed.

The choice is kept in the `localStorage` of the browser together with the version of the banner: `cookie_consent_accepted` means everything is accepted, `cookie_consent_necessary` means the necessary cookies only. Counters with “Load only after cookie consent” turned on wait for the consent. A script of your own that needs the consent checks the first key and listens for the `cookie-consent-accepted` event on `document`.
