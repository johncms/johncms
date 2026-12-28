<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Johncms\Smilies\Application\Exceptions\SmileySetFormException;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesMap;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;

final readonly class SaveSmileySetUseCase
{
    public const int NAME_LENGTH = 100;

    public function __construct(
        private SmileyRepositoryInterface $repository,
        private SmiliesMap $map,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @param array<string, string> $names    By the code of the language.
     * @param string                $required The language that has to be filled in.
     * @throws SmileySetFormException
     */
    public function create(array $names, string $required, bool $staff, bool $active): SmileySet
    {
        $set = $this->repository->createSet($this->validNames($names, $required), $staff, $active);
        $this->map->refresh();

        return $set;
    }

    /**
     * The names are replaced as a whole, those of the languages missing from the form included.
     *
     * @param array<string, string> $names    By the code of the language.
     * @param string                $required The language that has to be filled in.
     * @throws SmileySetFormException
     */
    public function update(SmileySet $set, array $names, string $required, bool $staff, bool $active): void
    {
        $this->repository->updateSet($set, $this->validNames($names, $required), $staff, $active);
        $this->map->refresh();
    }

    /**
     * @param array<string, string> $names
     * @return array<string, string>
     * @throws SmileySetFormException
     */
    private function validNames(array $names, string $required): array
    {
        $names = array_filter(array_map(trim(...), $names), static fn (string $name): bool => $name !== '');
        $checked = $names + [$required => ''];

        $this->validator
            ->validate($checked, array_map(static fn (): array => [new StringLength(max: self::NAME_LENGTH)], $checked))
            ->throwIfInvalid(static fn (array $errors): SmileySetFormException => new SmileySetFormException($errors));

        return $names;
    }
}
