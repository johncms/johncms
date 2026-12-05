<?php

declare(strict_types=1);

namespace Johncms\Reactions\Application;

use Johncms\Reactions\Application\DTO\ReactionBarDTO;

/** The reactions a page of objects shows under each of them, for the module that lists them. */
interface ReactionBarsInterface
{
    /**
     * Read at once for the whole page. Empty when the reactions of the site are off.
     *
     * @param array<int, bool> $open Whether each object takes new reactions, by its id.
     * @param list<int>        $bans Kinds of ban that keep their holder from reacting to objects of the kind.
     * @return array<int, ReactionBarDTO> By the id of the object.
     */
    public function bars(string $subjectType, array $open, array $bans = [1]): array;
}
