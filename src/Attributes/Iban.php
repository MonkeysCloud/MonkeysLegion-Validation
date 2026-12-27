<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Attributes;

use Attribute;
use Iban\Validation\Validator;
use MonkeysLegion\Validation\Contracts\ConstraintInterface;
use MonkeysLegion\Validation\ValidationError;

/** Checks a supported country's IBAN structure and checksum, not account existence. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class Iban implements ConstraintInterface
{
    public function __construct(public string $message = 'Value must be a valid IBAN.') {}

    public function validate(mixed $value, string $field, object $dto): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && strlen($value) <= 64 && preg_match('/\A[A-Za-z0-9]+(?: [A-Za-z0-9]+)*\z/', $value)) {
            if ((new Validator())->validate(strtoupper(str_replace(' ', '', $value)))) {
                return null;
            }
        }

        return new ValidationError($field, $this->message);
    }
}
