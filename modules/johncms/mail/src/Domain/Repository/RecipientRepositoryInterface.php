<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Repository;

use Johncms\Modules\Mail\Domain\DTO\RecipientDTO;

/** The users a message can be addressed to. */
interface RecipientRepositoryInterface
{
    public function find(int $id): ?RecipientDTO;

    /**
     * Users whose name starts with the prefix, except the one searching, by name.
     *
     * @return list<RecipientDTO>
     */
    public function search(string $prefix, int $exceptUserId, int $limit): array;
}
