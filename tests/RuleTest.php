<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Tests;

use MonkeysLegion\Validation\Attributes as Assert;
use MonkeysLegion\Validation\Rule;
use MonkeysLegion\Validation\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RuleTest extends TestCase
{
    public function testRulesAreReusableAndStopAtFirstFailure(): void
    {
        $base = Rule::make()->length(2, 8);
        $required = $base->required()->then(new Assert\Choice(['blue'], 'Choose blue.'));

        self::assertTrue($base->check(null)->isValid);
        self::assertFalse($required->check(null)->isValid);
        self::assertTrue($required->check('blue')->isValid);
        self::assertTrue($base->check('pink')->isValid);
        self::assertSame('Choose blue.', $required->check('pink', 'color')->firstError('color'));
        self::assertSame([['field' => 'color', 'message' => 'Length constraint violated.']], $required->check('x', 'color')->toArray());
        self::assertFalse($required->check([])->isValid);
        self::assertFalse($base->check(new \stdClass())->isValid);
        self::assertTrue($base->check('éé')->isValid);
    }

    public function testCoreConstraintsAndCrossFieldContext(): void
    {
        self::assertTrue(Rule::make()->required()->email()->check('sam@example.test')->isValid);
        self::assertFalse(Rule::make()->email()->check('bad')->isValid);
        self::assertTrue(Rule::make()->range(0, 10)->check('5')->isValid);
        self::assertFalse(Rule::make()->range(0, 10)->check('zero')->isValid);
        self::assertFalse(Rule::make()->range(0, 10)->check(11)->isValid);
        $context = new class {
            public string $name = 'Sam';
        };
        self::assertTrue(Rule::make(new Assert\SameAs('name'))->check('Sam', 'confirmation', $context)->isValid);
    }

    #[TestWith(['*/15 8-17 * * MON-FRI', true])]
    #[TestWith(['@daily', true])]
    #[TestWith(['61 * * * *', false])]
    #[TestWith(['0 0 * * * /bin/true', false])]
    #[TestWith([['* * * * *'], false])]
    public function testCron(mixed $input, bool $valid): void
    {
        self::assertSame($valid, Rule::make()->cron()->check($input)->isValid);
    }

    #[TestWith(['de89 3704 0044 0532 0130 00', true])]
    #[TestWith(['GB82WEST12345698765432', true])]
    #[TestWith(['DE88370400440532013000', false])]
    #[TestWith(['DE89-370400440532013000', false])]
    #[TestWith(['DE8937040044', false])]
    public function testIban(string $input, bool $valid): void
    {
        self::assertSame($valid, Rule::make()->iban()->check($input)->isValid);
    }

    #[TestWith(['de 123456789', true])]
    #[TestWith(['EL123456789', true])]
    #[TestWith(['NL123456789B01', true])]
    #[TestWith(['GB123456789', false])]
    #[TestWith(['DE12345678', false])]
    #[TestWith(['DE123456789\t', false])]
    public function testEuVatFormat(string $input, bool $valid): void
    {
        self::assertSame($valid, Rule::make()->euVatFormat()->check($input)->isValid);
    }

    public function testDomainAttributesWorkOnADtoWithCustomMessages(): void
    {
        $dto = new class {
            #[Assert\Cron('Choose a schedule.')]
            public string $schedule = 'not a schedule';
            #[Assert\Iban]
            public ?string $iban = null;
            #[Assert\EuVatFormat]
            public string $vat = '';
        };
        self::assertSame([['field' => 'schedule', 'message' => 'Choose a schedule.']], (new Validator())->validate($dto)->toArray());
    }
}
