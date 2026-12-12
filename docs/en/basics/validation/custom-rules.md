---
source: 90c92a4b5
---

# Custom validation rules

A module can add its own rule without changing the core. The approach depends on what you need to check.

## Wrapper for a built-in Symfony rule

If `symfony/validator` already implements the check (for example, `Regex`, `Ip`, or `Url`), write two classes: a rule object and a factory that converts it to a constraint.

The **rule object** describes the options available to the form developer. It does not know about the validation engine:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Validation;

use Johncms\Validator\Rules\RequiresValueInterface;

final readonly class PhoneNumber implements RequiresValueInterface
{
    public function __construct(
        private bool $allowEmpty = false,
        private ?string $message = null,
    ) {
    }

    public function allowEmpty(): bool
    {
        return $this->allowEmpty;
    }

    public function message(): ?string
    {
        return $this->message;
    }
}
```

Implement `RequiresValueInterface` if an empty value should be an error (a non-empty check will run before the rule). If the rule always allows an empty value, implement `RuleInterface` with its single `message()` method.

The **factory** builds the constraint:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Validation;

use Johncms\Validator\RuleConstraintFactoryInterface;
use Johncms\Validator\Rules\RuleInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Regex;

final readonly class PhoneNumberRuleFactory implements RuleConstraintFactoryInterface
{
    public static function ruleClass(): string
    {
        return PhoneNumber::class;
    }

    public function create(RuleInterface $rule): Constraint
    {
        return new Regex(
            pattern: '/^\+?\d{10,15}$/',
            message: d__('my-module', 'Enter the phone number in international format'),
        );
    }
}
```

The factory can also return a list of constraints if one rule checks several conditions.

No registration is needed: factories are found automatically by their interface. The classes only need to be in the `src/` directory of a module loaded into the container.

## Rule with a custom check

When the check is custom, such as a database lookup, session value, or visitor information, a wrapper does not help. In this case, the rule itself is a constraint:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Validation;

use Johncms\Validator\Rules\RequiresValueInterface;
use Symfony\Component\Validator\Constraint;

final class PromoCode extends Constraint implements RequiresValueInterface
{
    public string $message;

    private readonly ?string $ruleMessage;

    public function __construct(
        private readonly bool $allowEmpty = false,
        ?string $message = null,
    ) {
        parent::__construct([]);

        $this->ruleMessage = $message;
        $this->message = $message ?? d__('my-module', 'Invalid promo code');
    }

    public function allowEmpty(): bool
    {
        return $this->allowEmpty;
    }

    public function message(): ?string
    {
        return $this->ruleMessage;
    }

    public function validatedBy(): string
    {
        return PromoCodeValidator::class;
    }
}
```

The check itself lives in the validator class. It receives dependencies through its constructor like any other container service:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\Validation;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class PromoCodeValidator extends ConstraintValidator
{
    public function __construct(private readonly PromoCodeRepositoryInterface $promoCodes)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (! $constraint instanceof PromoCode) {
            throw new UnexpectedValueException($constraint, PromoCode::class);
        }

        // Empty values are handled by the preceding required-value check
        if ($value === null || $value === '') {
            return;
        }

        if ($this->promoCodes->isActive((string) $value)) {
            return;
        }

        $this->context->buildViolation($constraint->message)->addViolation();
    }
}
```

::: danger
Do not access the container from a validator with `di(...)`. Pass dependencies through the constructor so the rule can be tested without starting the whole application.
:::

### Values in the message text

If a message contains a placeholder, set its value when building the violation:

```php
$this->context->buildViolation($constraint->message)
    ->setParameter('%value%', (string) $remainingSeconds)
    ->addViolation();
```

## Message translations

The message text must be included in translation files. The `composer translate-scan` scanner collects it. The scanner sees only literal calls to translation functions, so:

```php
// Correct: the string will be included in the .pot file
$this->message = $message ?? d__('my-module', 'Invalid promo code');

// Incorrect: the scanner will not see a property's default value,
// and the message will not be translated
public string $message = 'Invalid promo code';
```

Write placeholders in the `%name%` format. After adding a message, run `composer translate-scan`, then `composer translate`. See [Localization](../../../localization/translating.md) (in Russian) for details.

## Access to other form fields

The validator checks the whole data array at once, so a custom validator can access the other fields:

```php
$allFields = $this->context->getRoot();
```

This is useful for rules that compare fields, such as checking that a password and its confirmation match.
