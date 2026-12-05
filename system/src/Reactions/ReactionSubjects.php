<?php

declare(strict_types=1);

namespace Johncms\Reactions;

/**
 * The kinds of object the modules let members react to, collected from what they tagged.
 *
 * The subjects are built on the first question, not with this service: a subject may itself
 * depend, through its module, on a service that deletes reactions.
 */
final class ReactionSubjects
{
    /** @var array<string, ReactionSubjectInterface>|null */
    private ?array $subjects = null;

    /**
     * @param iterable<ReactionSubjectInterface> $tagged
     */
    public function __construct(private readonly iterable $tagged)
    {
    }

    /** Null when no module that is switched on declares the kind. */
    public function get(string $type): ?ReactionSubjectInterface
    {
        if ($this->subjects === null) {
            $this->subjects = [];
            foreach ($this->tagged as $subject) {
                $this->subjects[$subject->type()] = $subject;
            }
        }

        return $this->subjects[$type] ?? null;
    }
}
