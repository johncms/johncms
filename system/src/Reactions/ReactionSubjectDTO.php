<?php

declare(strict_types=1);

namespace Johncms\Reactions;

/**
 * An object of a module as its reactions see it.
 */
final readonly class ReactionSubjectDTO
{
    /**
     * @param int|null  $ownerId Who wrote the object, told of the reactions; null when nobody known did.
     * @param bool      $open    Whether new reactions are taken; those already put are shown when not.
     * @param list<int> $bans    Kinds of ban that keep their holder from reacting here.
     * @param string    $title   Where the object is, as plain text, for the notification of its owner: the name of the topic.
     * @param string    $url     Address of the object itself, for the same notification.
     */
    public function __construct(
        public string $type,
        public int $id,
        public ?int $ownerId = null,
        public bool $open = true,
        public array $bans = [1],
        public string $title = '',
        public string $url = '',
    ) {
    }
}
