<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation;

use MonkeysLegion\Validation\Attributes as Assert;
use MonkeysLegion\Validation\Contracts\ConstraintInterface;
use stdClass;

/** Immutable, ordered constraint builder for values without DTO attributes. */
final class Rule implements ConstraintInterface
{
    /** @param list<ConstraintInterface> $constraints */
    private function __construct(private readonly array $constraints) {}

    public static function make(ConstraintInterface ...$constraints): self
    {
        return new self(array_values($constraints));
    }

    public function then(ConstraintInterface $constraint): self
    {
        return new self([...$this->constraints, $constraint]);
    }

    public function required(): self
    {
        return $this->then(new Assert\NotBlank());
    }

    public function type(string $type): self
    {
        return $this->then(new Assert\Type($type));
    }

    public function email(): self
    {
        return $this->then(new Assert\Email());
    }

    public function length(int $min = 0, int $max = PHP_INT_MAX): self
    {
        return $this->type('string')->then(new Assert\Length($min, $max));
    }

    public function range(int|float $min, int|float $max): self
    {
        return $this->then(new Assert\Numeric())->then(new Assert\Range($min, $max));
    }

    public function cron(): self
    {
        return $this->then(new Assert\Cron());
    }

    public function iban(): self
    {
        return $this->then(new Assert\Iban());
    }

    public function euVatFormat(): self
    {
        return $this->then(new Assert\EuVatFormat());
    }

    public function validate(mixed $value, string $field, object $dto): ?ValidationError
    {
        foreach ($this->constraints as $constraint) {
            $error = $constraint->validate($value, $field, $dto);
            if ($error !== null) {
                return $error;
            }
        }

        return null;
    }

    public function check(mixed $value, string $field = 'value', ?object $context = null): ValidationResult
    {
        $error = $this->validate($value, $field, $context ?? new stdClass());

        return new ValidationResult($error === null ? [] : [$error]);
    }
}
