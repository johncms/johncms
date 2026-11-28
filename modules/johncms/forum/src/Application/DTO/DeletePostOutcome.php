<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\DTO;

/**
 * What became of a post sent for deletion. The only post of a topic takes the topic with it.
 */
enum DeletePostOutcome
{
    case PostHidden;
    case PostDeleted;
    case TopicHidden;
    case TopicDeleted;
}
