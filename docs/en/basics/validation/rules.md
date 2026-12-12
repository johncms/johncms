---
source: 90c92a4b5
---

# Validation rules

All rules are in the `Johncms\Validator\Rules` namespace. Parameters are passed as named constructor arguments, so specify only values that differ from the defaults.

Common parameters for most rules:

* **allowEmpty** — allow an empty value. The default is `false`: a field with rules is required. See [the overview](index.md#required-and-optional-fields).
* **message** — custom error text instead of the default.

## NotEmpty — value is not empty

Checks that a field is not empty. A separate rule is rarely needed because other rules already require a value. Use it when the field has no other requirements.

```php
'admin_login' => [new NotEmpty()],
```

`null`, an empty string, a string containing only spaces, an empty array, and `false` count as empty. Zero (`0`, `0.0`, `'0'`) does not.

## StringLength — string length

```php
// From 2 to 50 characters
'name' => [new StringLength(min: 2, max: 50)],

// At least 6 characters
'password' => [new StringLength(min: 6)],

// At most 250 characters; the field may be empty
'meta_keywords' => [new StringLength(max: 250, allowEmpty: true)],
```

| Parameter | Default | Description       |
| --------- | ------- | ----------------- |
| `min`     | `null`  | Minimum length    |
| `max`     | `null`  | Maximum length    |

Length is counted in characters, not bytes. The rule rejects values that are not strings, such as numbers: a field declared as text must be received as text.

## EmailAddress — email address

```php
// Check the address format
'email' => [new EmailAddress()],

// Also check that the domain exists and accepts email
'email' => [new EmailAddress(checkMxRecord: true)],
```

| Parameter        | Default | Description                                              |
| ---------------- | ------- | -------------------------------------------------------- |
| `checkMxRecord`  | `false` | Check the domain's MX or A records (a DNS request)       |

DNS checks require network access and are noticeably slower than format checks. Enable them where the address must be able to receive email, such as registration or changing an address in a profile.

## Between — value is in a range

The range includes its boundaries.

```php
'day'   => [new Between(min: 1, max: 31)],
'year'  => [new Between(min: 1900, max: 3000)],
```

A value that is not a number fails validation. A numeric string (`'5'`) counts as a number.

## InArray — value is in a list

```php
'sex' => [new InArray(haystack: Gender::values())],
```

| Parameter  | Default | Description                         |
| ---------- | ------- | ----------------------------------- |
| `haystack` | `[]`    | List of allowed values              |
| `strict`   | `false` | Strict comparison (including type)  |

Comparison is not strict by default because forms submit strings: the value `"1"` matches the list `[1, 2]`. If types matter, for example when the list comes from an enum, set `strict: true`.

## Identical — value matches a token

Comparison is strict: `1` and `'1'` are different values.

```php
// The consent checkbox must be checked
'consent_1' => [new Identical(token: '1', message: __('You must accept the agreement'))],

// The honeypot field for bots must remain empty
'website' => [new Identical(token: '', allowEmpty: true)],
```

| Parameter | Description                 |
| --------- | --------------------------- |
| `token`   | Value to compare against    |

## Captcha — verification code

Checks the answer for the captcha selected in the site settings. The captcha decides how to do this: the built-in captcha compares the value with the code in the session without regard to case; an external service is asked to verify the submitted token.

```php
'code' => [new Captcha(scope: 'feedback')],
```

| Parameter | Default     | Description                         |
| --------- | ----------- | ----------------------------------- |
| `scope`   | `'default'` | Name of the form protected by captcha |

The scope must match the one used when the form requested a challenge, or the answer will be checked in the wrong place. See [Captcha](../../../basics/captcha.md) (in Russian) for details.

## Flood — protection against frequent submissions

Checks whether the visitor submitted a message too recently. It does not check a field value, so this rule applies to the whole form.

```php
use Johncms\Validator\ValidationResult;

$rules[ValidationResult::FORM_KEY] = [new Flood()];
```

The message includes the number of seconds left to wait.

## Ban — check visitor bans

This is also a form-level rule: it checks the visitor, not a field.

```php
$rules[ValidationResult::FORM_KEY] = [new Flood(), new Ban(bans: [1, 13])];
```

| Parameter | Default | Description                                                   |
| --------- | ------- | ------------------------------------------------------------- |
| `bans`    | `[1]`   | Ban types that prevent submission                             |

## ModelExists — record exists in the database

Checks that the model's table contains a row whose specified field equals the value being checked.

```php
'user_id' => [
    new ModelExists(model: User::class, field: 'id'),
],
```

| Parameter | Default | Description                         |
| --------- | ------- | ----------------------------------- |
| `model`   | —       | Eloquent model class                |
| `field`   | —       | Table field to search               |
| `exclude` | `null`  | Closure that narrows the query      |

## ModelNotExists — record does not exist in the database

The opposite rule: validation fails if a record is found. Use it to check whether a name is taken and to prevent duplicate submissions.

```php
// The username is not taken
'name' => [
    new StringLength(min: 2, max: 20),
    new ModelNotExists(model: User::class, field: 'name'),
],

// The same message from this visitor in the last 10 minutes is a duplicate
'message' => [
    new StringLength(min: 4),
    new ModelNotExists(
        model: GuestbookEntry::class,
        field: 'text',
        exclude: function ($query): void {
            $query->where('user_id', $this->user->id)
                ->where('time', '>', time() - 600);
        },
    ),
],
```

The `exclude` parameter accepts a closure that receives the query builder and adds conditions to it. This lets the rule use the rest of the form data; rules themselves see only their own field's value.

## MxRecord — domain accepts email

Checks whether the domain in the address has an MX or A record. Usually you do not need this rule separately: enable it on `EmailAddress` with the `checkMxRecord` parameter. Use it directly when validating an address in parts.

```php
'email' => [new EmailAddress(), new MxRecord()],
```

The rule silently skips a value without an `@` symbol. `EmailAddress` reports that it is not an address, avoiding two messages for the same error.
