<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Exceptions;

use RuntimeException;

final class MissingFieldsException extends RuntimeException
{
    /** @param non-empty-list<string> $fields */
    public function __construct(string $dtoClass, public readonly array $fields)
    {
        parent::__construct("{$dtoClass} is missing required fields: " . implode(', ', $fields));
    }
}
