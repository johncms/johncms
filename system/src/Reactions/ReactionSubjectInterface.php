<?php

declare(strict_types=1);

namespace Johncms\Reactions;

/**
 * An object of a module that members react to with the smilies the site allows.
 *
 * The module implements it once per kind of object; the container tags it. The core never knows
 * the tables of the module: it asks here whether an object exists and whether it takes reactions.
 */
interface ReactionSubjectInterface
{
    /** Key of the kind of object, stored with every reaction. At most 32 characters, never renamed. */
    public function type(): string;

    /** The object, or null when it does not exist or the current visitor may not see it. */
    public function find(int $id): ?ReactionSubjectDTO;
}
