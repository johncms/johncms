---
source: 82a5557f65
---

# Validation

## Why a validator

Almost every form has required fields, values to check against the database, email addresses, text lengths, or lists of allowed values. A validator handles this routine work: you describe the rules, and it checks the data and returns messages explaining what is wrong.

JohnCMS uses [symfony/validator](https://symfony.com/doc/current/validation.html) internally, but you do not see it in module code. Rules are JohnCMS objects, and the engine is hidden behind an interface. This makes it possible to replace the engine without rewriting forms.

::: warning
Before version 10.0, the validator was created with `new \Johncms\Validator\Validator($data, $rules)`, and rules were specified as strings. This class has been removed. See the table at the end of this page for how to migrate old code.
:::

## Quick start

The validator is injected through the `Johncms\Validator\ValidatorInterface` interface. You do not need to create it manually.

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Controllers;

use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Validator\Rules\EmailAddress;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;

final readonly class FeedbackController
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $formData = [
            'name'    => $request->body('name', ''),
            'email'   => $request->body('email', ''),
            'message' => $request->body('message', ''),
        ];

        $result = $this->validator->validate($formData, [
            'name'    => [new StringLength(min: 2, max: 50)],
            'email'   => [new EmailAddress()],
            'message' => [new StringLength(min: 10, max: 5000)],
        ]);

        if ($result->isValid()) {
            // Save the data
        }

        return new ViewResponse('@my-module/public/form.twig', [
            'errors' => $result->getErrors(),
        ]);
    }
}
```

The first argument of `validate()` is the data array, usually collected from the request. The second is the rules array: each key matches a field name, and its value is the list of rules applied to that field.

The data may contain more fields than the rules describe; the validator ignores extra fields. A field with rules that is missing from the data is checked as an empty value.

## Validation result

`validate()` returns an immutable `Johncms\Validator\ValidationResult` object. Methods that change its errors return a new object.

| Method                         | What it does                                                       |
| ------------------------------ | ------------------------------------------------------------------ |
| `isValid()`                    | `true` if there are no errors                                      |
| `getErrors()`                  | Array of `field name => list of messages`                          |
| `hasError('email')`            | Whether the field has errors                                       |
| `getFirstError('email')`       | The first field message, or `null`                                 |
| `withError('field', 'text')`   | A new result with an added error                                   |
| `merge($otherResult)`          | Merges two results                                                 |
| `throwIfInvalid($factory)`     | Throws an exception if the result is invalid                       |

Pass the array from `getErrors()` to the template as is. The `@theme/components/field-errors.twig` component and the rest of the markup expect this structure:

```twig
<input name="email" class="form-control {{ errors.email is defined ? 'is-invalid' }}">
{% include '@theme/components/field-errors.twig' with {errors: errors.email|default([])} only %}
```

### Errors found after validation

Sometimes the reason for rejecting data is known only after checking the rules. For example, a section cannot be its own parent. Add this error to the result instead of converting it to an array:

```php
$result = $this->validator->validate($fields, ['name' => [new StringLength(min: 2, max: 150)]]);

if ($this->wouldCreateCycle($section, $fields['parent'])) {
    $result = $result->withError('parent', __('Choose another parent section'));
}
```

### Throw an exception instead

If the calling code handles form errors instead of the controller, it may be more convenient to throw a domain exception directly:

```php
$this->validator->validate($formData, $rules)->throwIfInvalid(
    static fn (array $errors): EditProfileException => new EditProfileException($errors)
);
```

## Required and optional fields

**A field with rules is required unless you explicitly say otherwise.**

```php
$rules = [
    // Required: an empty value will fail validation
    'name'          => [new StringLength(min: 2, max: 50)],

    // Optional: may be empty, but if set cannot exceed 250 characters
    'meta_keywords' => [new StringLength(max: 250, allowEmpty: true)],
];
```

`null`, an empty string, a string containing only spaces, an empty array, and `false` count as empty. Zero in any form (`0`, `0.0`, `'0'`) does **not** count as empty; it is a value.

The `allowEmpty` parameter is available for every rule where it makes sense. Set it deliberately: it is the only place that records whether a visitor may leave a field blank or must fill it in.

## Form-wide errors

Some rules check the circumstances of submission rather than a field value: whether the visitor is flooding the form or has a ban. Put these rules under the reserved `ValidationResult::FORM_KEY` (`_form`) key:

```php
use Johncms\Validator\Rules\Ban;
use Johncms\Validator\Rules\Flood;
use Johncms\Validator\ValidationResult;

$rules = [
    'message'                  => [new StringLength(min: 4)],
    ValidationResult::FORM_KEY => [new Flood(), new Ban(bans: [1, 13])],
];
```

Display these messages above the form in the template:

```twig
{% include '@theme/components/alert.twig' with {alert_type: 'alert-danger', alert: errors._form|default([])} only %}
```

## Rule order

Rules for a field run in order and stop at the first error. This means there is always one message under a field, rather than one for each failed rule. Put simple rules first and complex ones later: check the length before querying the database.

## Custom messages

Every rule has a `message` parameter that replaces the default text:

```php
new Identical(token: '1', message: __('You must accept the agreement'))
```

The message belongs to one rule and does not affect other form fields.

## Next steps

* [Validation rules](rules.md) — a reference for all built-in rules.
* [Custom rules](custom-rules.md) — how to add a rule in your module.
* [CSRF protection](../csrf.md) — request authenticity checks, which are no longer validation rules.

## What changed in 10.0

| Before                                                     | After                                                         |
| ---------------------------------------------------------- | ------------------------------------------------------------- |
| `new \Johncms\Validator\Validator($data, $rules)`      | Inject `ValidatorInterface`, call `validate()`                 |
| `'name' => ['NotEmpty', 'StringLength' => ['min' => 2]]`   | `'name' => [new StringLength(min: 2)]`                         |
| `$validator->isValid()` / `getErrors()`                    | `$result->isValid()` / `$result->getErrors()`                  |
| Third constructor argument: messages for the whole form    | `message` parameter on an individual rule                     |
| `Csrf` rule                                                | Middleware performs the check; there is no rule               |
| `Flood` and `Ban` on the `csrf_token` field                | `ValidationResult::FORM_KEY` key                               |
| Whether a field was required depended on the rule          | Rules require a value unless `allowEmpty: true` is specified  |

Rules from the previous engine that are not used anywhere in JohnCMS (file, `Date`, `Ip`, `Uri`, `Regex`, `Hostname`, and others) were not migrated. If your module needs one, write a [custom rule](custom-rules.md).
