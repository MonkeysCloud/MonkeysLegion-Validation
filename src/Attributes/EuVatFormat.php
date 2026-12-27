<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Attributes;

use Attribute;
use MonkeysLegion\Validation\Contracts\ConstraintInterface;
use MonkeysLegion\Validation\ValidationError;

/** Checks EU VAT identifier shape only; it does not check registration or a national checksum. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class EuVatFormat implements ConstraintInterface
{
    private const array FORMATS = [
        'AT' => 'U[0-9]{8}', 'BE' => '[01][0-9]{9}', 'BG' => '[0-9]{9,10}',
        'CY' => '[0-9]{8}[A-Z]', 'CZ' => '[0-9]{8,10}', 'DE' => '[0-9]{9}',
        'DK' => '[0-9]{8}', 'EE' => '[0-9]{9}', 'EL' => '[0-9]{9}',
        'ES' => '[A-Z0-9][0-9]{7}[A-Z0-9]', 'FI' => '[0-9]{8}',
        'FR' => '[0-9A-HJ-NP-Z]{2}[0-9]{9}', 'HR' => '[0-9]{11}', 'HU' => '[0-9]{8}',
        'IE' => '(?:[0-9]{7}[A-W][A-IW]?|[0-9][A-Z*+][0-9]{5}[A-W])',
        'IT' => '[0-9]{11}', 'LT' => '(?:[0-9]{9}|[0-9]{12})', 'LU' => '[0-9]{8}',
        'LV' => '[0-9]{11}', 'MT' => '[0-9]{8}', 'NL' => '[0-9]{9}B[0-9]{2}',
        'PL' => '[0-9]{10}', 'PT' => '[0-9]{9}', 'RO' => '[0-9]{2,10}',
        'SE' => '[0-9]{10}01', 'SI' => '[0-9]{8}', 'SK' => '[0-9]{10}',
    ];

    public function __construct(public string $message = 'Value must have an EU VAT number format.') {}

    public function validate(mixed $value, string $field, object $dto): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && strlen($value) <= 32) {
            $compact = strtoupper(str_replace(' ', '', $value));
            $pattern = self::FORMATS[substr($compact, 0, 2)] ?? null;
            if ($pattern !== null && preg_match('/\A' . $pattern . '\z/', substr($compact, 2))) {
                return null;
            }
        }

        return new ValidationError($field, $this->message);
    }
}
