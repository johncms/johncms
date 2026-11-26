<?php

declare(strict_types=1);

namespace Tests\Unit\Validator;

use Johncms\Validator\RuleConstraintFactoryInterface;
use Johncms\Validator\Rules\RuleInterface;
use RuntimeException;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;

/** Builds the Length constraint for {@see LengthRuleStub}. */
final class LengthRuleFactoryStub implements RuleConstraintFactoryInterface
{
    public static function ruleClass(): string
    {
        return LengthRuleStub::class;
    }

    public function create(RuleInterface $rule): Constraint
    {
        if (! $rule instanceof LengthRuleStub) {
            throw new RuntimeException('The factory was handed a rule it does not build.');
        }

        return new Length(min: $rule->min, max: $rule->max);
    }
}
