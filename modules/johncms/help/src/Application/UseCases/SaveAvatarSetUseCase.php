<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Modules\Help\Application\Exceptions\AvatarSetFormException;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;

final readonly class SaveAvatarSetUseCase
{
    public const int NAME_LENGTH = 100;

    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @param array<string, string> $names    By the code of the language.
     * @param string                $required The language that has to be filled in.
     * @throws AvatarSetFormException
     */
    public function create(array $names, string $required, bool $active): AvatarSet
    {
        return $this->catalog->createSet($this->validNames($names, $required), $active);
    }

    /**
     * The names are replaced as a whole. A language that is not in the form loses its name too, or
     * switching it on later would bring back what the set was called before it was renamed.
     *
     * @param array<string, string> $names    By the code of the language.
     * @param string                $required The language that has to be filled in.
     * @throws AvatarSetFormException
     */
    public function update(AvatarSet $set, array $names, string $required, bool $active): void
    {
        $this->catalog->updateSet($set, $this->validNames($names, $required), $active);
    }

    /**
     * @param array<string, string> $names
     * @return array<string, string>
     * @throws AvatarSetFormException
     */
    private function validNames(array $names, string $required): array
    {
        $names = array_filter(array_map(trim(...), $names), static fn (string $name): bool => $name !== '');
        $checked = $names + [$required => ''];

        $this->validator
            ->validate($checked, array_map(static fn (): array => [new StringLength(max: self::NAME_LENGTH)], $checked))
            ->throwIfInvalid(static fn (array $errors): AvatarSetFormException => new AvatarSetFormException($errors));

        return $names;
    }
}
