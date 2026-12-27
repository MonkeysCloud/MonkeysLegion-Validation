<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Attributes;

use Attribute;
use Cron\CronExpression;
use MonkeysLegion\Validation\Contracts\ConstraintInterface;
use MonkeysLegion\Validation\ValidationError;

/** Schedule syntax supported by cron-expression (not a crontab command line). */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class Cron implements ConstraintInterface
{
    public function __construct(public string $message = 'Value must be a valid cron expression.') {}

    public function validate(mixed $value, string $field, object $dto): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) && strlen($value) <= 256 && CronExpression::isValidExpression($value)
            ? null : new ValidationError($field, $this->message);
    }
}
