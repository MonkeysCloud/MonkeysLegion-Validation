# MonkeysLegion Validation

Attribute‑driven **DTO binding & validation** for the [MonkeysLegion](https://github.com/monkeyscloud) PHP 8.4 framework — self-validating constraints, property hooks, PSR-15 middleware.

---

## ✨ Features

* **Self-validating constraints** — each `#[Email]`, `#[NotBlank]`, etc. validates itself (no monolithic if/else chain)
* **PHP 8.4 property hooks** — `$result->isValid`, `$result->errors`, `$result->errorCount`
* **Built-in constraints** — strings, numbers, dates, collections, networking, cross-field, and more
* **Fluent rules** — compose and reuse constraints without defining a DTO
* **Automatic DTO binding** — JSON body + query parameters → strongly‑typed DTO
* **PSR‑15 middleware** — validates, returns `422 Unprocessable Entity` on failure
* **ValidationResult** — structured result object with field-level error queries
* **ValidationException** — throwable with full result for catch-and-inspect
* **Zero magic** — no doctrine proxies, only native PHP reflection & attributes
* **Extensible** — implement `ConstraintInterface` in a single class to add constraints

---

## 🛠 Requirements

| | Minimum |
|---|---|
| PHP | **8.4** |
| Extensions | `ext-json`, `ext-mbstring` |
| PSR | `psr/http-message ^2.0`, `psr/http-server-handler ^1.0`, `psr/http-server-middleware ^1.0` |

---

## 🚀 Installation

```bash
composer require monkeyscloud/monkeyslegion-validation:^2.0
```

---

## ⚡ Quick Start

### 1. Define a DTO with constraints

```php
<?php
declare(strict_types=1);

namespace App\Dto;

use MonkeysLegion\Validation\Attributes as Assert;

final readonly class CreateUserRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email,

        #[Assert\NotBlank]
        #[Assert\Length(min: 8, max: 64)]
        public string $password,

        #[Assert\SameAs(otherField: 'password')]
        public string $confirmPassword,
    ) {}
}
```

### 2. Validate directly

```php
use MonkeysLegion\Validation\Validator;

$validator = new Validator();
$result = $validator->validate($dto);

if (!$result->isValid) {
    foreach ($result->errors as $error) {
        echo "{$error->field}: {$error->message}\n";
    }
}

// Or throw on failure:
$result->throwIfInvalid();
```

### 3. Use the helper function

```php
$result = validate($dto);

if ($result->hasErrorsFor('email')) {
    echo $result->firstError('email');
}
```

### Validate standalone values with fluent rules

```php
use MonkeysLegion\Validation\Attributes as Assert;
use MonkeysLegion\Validation\Rule;

$email = Rule::make()->required()->email();
$result = $email->check($submittedEmail, 'email');

$schedule = Rule::make()->required()->cron();
$paymentId = Rule::make()->required()->iban();
$vatNumber = Rule::make(new Assert\EuVatFormat('Enter a country-prefixed EU VAT number.'));
```

Each builder call returns a new rule. Rules evaluate in order and return the first error for that value, unlike DTO validation which collects errors. Use `then()` to append any `ConstraintInterface` implementation, and pass the parent object as `context` to `check()` for cross-field constraints. `required()` uses the same blank-value semantics as `NotBlank`; `length()` requires a string, and `range()` requires a numeric value before checking the bounds.

`#[Cron]`, `#[Iban]` and `#[EuVatFormat]` also work directly on DTO properties. They accept `null` and empty strings unless paired with `#[NotBlank]`. Cron checks schedule syntax and supported aliases, not whether a job can run. IBAN checks country structure and checksum offline, not whether an account exists. EU VAT format checks country-prefix and identifier shape only; it does **not** validate a national checksum, registration, or eligibility. Use a separate authoritative lookup where those guarantees are needed.

### 4. PSR-15 middleware integration

```php
use MonkeysLegion\Validation\DtoBinder;
use MonkeysLegion\Validation\Validator;
use MonkeysLegion\Validation\Middleware\ValidationMiddleware;

$middleware = new ValidationMiddleware(
    binder: new DtoBinder(new Validator()),
    responseFactory: $responseFactory,   // PSR-17 ResponseFactoryInterface
    streamFactory: $streamFactory,       // PSR-17 StreamFactoryInterface
    dtoMap: [
        'user.create' => \App\Dto\CreateUserRequest::class,
    ],
);
```

When validation fails the client receives:

```json
HTTP/1.1 422 Unprocessable Entity
Content-Type: application/json

{
  "errors": [
    { "field": "email", "message": "Value must be a valid e-mail." },
    { "field": "password", "message": "Length constraint violated." }
  ]
}
```

### Validation-only requests (opt-in)

Attach `PrecognitiveValidationMiddleware` **last** on a POST, PUT, PATCH, or DELETE route, after authentication, authorization, CSRF protection, and throttling. Use the same route and input as a normal submission. For example, bind this middleware to a named container entry in `config/app.php`:

```php
'user-create-validation' => static function ($c) {
    $factory = new \MonkeysLegion\Http\Factory\HttpFactory();
    return new \MonkeysLegion\Validation\Middleware\PrecognitiveValidationMiddleware(
        $c->get(\MonkeysLegion\Validation\DtoBinder::class),
        $factory,
        $factory,
        \App\Dto\CreateUserRequest::class,
    );
},
```

In the route's middleware list, place `user-create-validation` after your guards. The handler reads the validated `dto` request attribute, as shown below. On an opted-in route:

- `Precognition: true` validates the full DTO but never invokes the downstream action. Success is `204` with `Precognition-Success: true`; constraint errors, missing required fields, and mismatched field types return `422` with the usual `errors` list. Malformed JSON returns `400`. Preview responses echo `Precognition: true` and are not cacheable.
- Without `Precognition`, a valid request proceeds to the action. Other values or repeated headers are rejected with `400` rather than treated as submissions. This middleware checks types without scalar coercion for both previews and submissions; send typed JSON or normalize parsed form values before binding (for example, a numeric string is not an `int`). Existing uses of `DtoBinder` that do not opt into strict type checks keep their previous behavior.

Only send previews to explicitly configured routes; this header alone does not make other routes safe to call. Keep DTO constructors, validators, and middleware side-effect free where needed: only the downstream action is skipped. Put authorization in middleware, not in the skipped action. This is full-body validation, not partial-field filtering. For cross-origin use, explicitly allow the request header and expose `Precognition-Success` in the route's CORS policy.

### 5. Handler with validated DTO

```php
public function createUser(ServerRequestInterface $request): ResponseInterface
{
    /** @var CreateUserRequest $dto */
    $dto = $request->getAttribute('dto');

    $this->userService->register($dto->email, $dto->password);

    return $this->responseFactory->createResponse(201);
}
```

---

## 📦 Built-in Constraints

### Strings
| Attribute | Description |
|-----------|-------------|
| `#[NotBlank]` | Value must not be null, empty string, or empty array |
| `#[Email]` | Valid e-mail address |
| `#[Length(min, max)]` | String length within bounds (UTF-8) |
| `#[Pattern(regex)]` | Matches regular expression |
| `#[Alpha]` | Letters only |
| `#[Alnum]` | Letters and digits only |
| `#[Json]` | Valid JSON string |

### Numbers
| Attribute | Description |
|-----------|-------------|
| `#[Numeric]` | Value is numeric (`is_numeric`) |
| `#[Min(value)]` | Minimum numeric value |
| `#[Max(value)]` | Maximum numeric value |
| `#[Range(min, max)]` | Numeric range |
| `#[Decimal(scale)]` | Decimal with max scale digits |

### Collections
| Attribute | Description |
|-----------|-------------|
| `#[Count(min, max)]` | Array/iterable size within bounds |
| `#[Choice(choices)]` | Value in allowed list |

### Dates
| Attribute | Description |
|-----------|-------------|
| `#[Date(format)]` | Valid date (default: Y-m-d) |
| `#[After(otherField)]` | Date after another field |
| `#[Before(otherField)]` | Date before another field |

### Networking
| Attribute | Description |
|-----------|-------------|
| `#[Url]` | Valid URL |
| `#[Ip(allowV6)]` | Valid IP address |
| `#[UuidV4]` | Valid UUID v4 |

### Cross-field & Type
| Attribute | Description |
|-----------|-------------|
| `#[SameAs(otherField)]` | Must match another field |
| `#[Type(type)]` | PHP type check (string, int, float, bool, array, or class) |
| `#[Unique]` | Marker for uniqueness (consumer provides checker) |
| `#[Callback(fn)]` | Custom callable validation |

---

## 🪄 Creating Custom Constraints

Implement `ConstraintInterface` — the constraint is the validator:

```php
<?php
declare(strict_types=1);

namespace App\Validation;

use MonkeysLegion\Validation\Contracts\ConstraintInterface;
use MonkeysLegion\Validation\ValidationError;
use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class Slug implements ConstraintInterface
{
    public function __construct(
        public string $message = 'Value must be a valid URL slug.',
    ) {}

    public function validate(mixed $value, string $field, object $dto): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $value)) {
            return new ValidationError($field, $this->message);
        }

        return null;
    }
}
```

Now `#[Slug]` is usable on any DTO property — no registration needed.

---

## 🧪 Testing

```bash
composer test
# or
vendor/bin/phpunit
```

57 tests, 71 assertions covering all 24 constraints.

---

## 🗺 Roadmap

* 🌐 I18n-aware validation messages via `monkeyslegion-i18n`
* 📚 Constraint composition (`#[Each(new Email())]` style)
* 🔄 Async validation for remote checks (uniqueness, etc.)
* 🧰 CLI generator for DTO scaffolding

---

## 🙌 Contributing

1. Fork & create a feature branch.
2. Follow [MonkeysLegion v2 code standards](https://github.com/MonkeysCloud/MonkeysLegion/blob/main/monkeyslegion_v2_code_standards.md).
3. Add unit tests (`vendor/bin/phpunit`).
4. Open a PR.

---

## 📄 License

Released under the MIT License © 2026 MonkeysCloud.
