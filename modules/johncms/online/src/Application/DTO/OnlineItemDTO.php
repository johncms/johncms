<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Application\DTO;

use Johncms\Utils\UserAgentParser;
use Twig\Markup;

final readonly class OnlineItemDTO
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $isOnline,
        public string $profileUrl,
        public string $role,
        public string $lastVisit,
        public ?int $pageChanges,
        public string $sessionDuration,
        // A link to where the visitor is, markup by contract; null when there is nothing to show.
        public ?Markup $placeName,
        public string $ip,
        public string $ipViaProxy,
        public string $browser,
        public int $userAgentCount = 0,
        public ?int $secondsSinceActivity = null,
    ) {
    }

    public function getClientSummary(): string
    {
        $client = UserAgentParser::parse($this->browser);

        $browser = trim($client['browser'] . ' ' . $client['browserVersion']);

        return $client['bot'] ?: implode(' · ', array_filter([$browser, $client['os']]));
    }
}
