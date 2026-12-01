<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Domain\Repository;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Users\GuestSession;

interface OnlineGuestRepositoryInterface
{
    public function countOnline(): int;

    /**
     * @param list<string> $ips
     * @return array<string, int> Distinct nonempty User-Agent strings per active guest IP.
     */
    public function countUserAgentsByIp(array $ips): array;

    /**
     * @return Collection<int, GuestSession>
     */
    public function getOnline(int $limit, int $offset): Collection;
}
