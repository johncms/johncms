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

    /** @throws AvatarSetFormException */
    public function create(string $name, bool $active): AvatarSet
    {
        return $this->catalog->createSet($this->validName($name), $active);
    }

    /** @throws AvatarSetFormException */
    public function update(AvatarSet $set, string $name, bool $active): void
    {
        $this->catalog->updateSet($set, $this->validName($name), $active);
    }

    /** @throws AvatarSetFormException */
    private function validName(string $name): string
    {
        $name = trim($name);
        $this->validator
            ->validate(['name' => $name], ['name' => [new StringLength(max: self::NAME_LENGTH)]])
            ->throwIfInvalid(static fn (array $errors): AvatarSetFormException => new AvatarSetFormException($errors));

        return $name;
    }
}
