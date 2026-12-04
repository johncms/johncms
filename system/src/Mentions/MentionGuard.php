<?php

declare(strict_types=1);

namespace Johncms\Mentions;

use Johncms\Mentions\Exceptions\MentionLimitException;

/**
 * Refuses a text that mentions too many people, before it is saved: a module checks it with the
 * rest of its form and shows the message there.
 */
final readonly class MentionGuard
{
    public function __construct(
        private MentionParser $parser,
        private MentionLimits $limits,
    ) {
    }

    /**
     * @throws MentionLimitException
     */
    public function check(string $html): void
    {
        $max = $this->limits->maxPerText();
        if ($max === 0 || count($this->parser->logins($html)) <= $max) {
            return;
        }

        throw new MentionLimitException(sprintf(
            dn__('system', 'You can mention at most %d user in one message.', 'You can mention at most %d users in one message.', $max),
            $max,
        ));
    }
}
