<?php

declare(strict_types=1);

namespace Tests\Unit\Validator;

use Johncms\Validator\Rules\RequiresValueInterface;

/** A length rule for the tests of the rule compiler and the validator. */
final readonly class LengthRuleStub implements RequiresValueInterface
{
    public function __construct(
        public ?int $min = null,
        public ?int $max = null,
        private bool $allowEmpty = false,
        private ?string $message = null,
    ) {
    }

    public function allowEmpty(): bool
    {
        return $this->allowEmpty;
    }

    public function message(): ?string
    {
        return $this->message;
    }
}
