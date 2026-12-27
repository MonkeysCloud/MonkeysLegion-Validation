<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Exceptions;

use RuntimeException;

/** Supplied fields did not match their DTO constructor parameter types. */
final class InvalidFieldTypesException extends RuntimeException
{
    /** @param non-empty-list<string> $fields */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Invalid types for DTO fields: ' . implode(', ', $fields));
    }
}
