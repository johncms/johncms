<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Infrastructure\Persistence\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Online\Domain\Repository\OnlineGuestRepositoryInterface;
use Johncms\Users\GuestSession;

class EloquentOnlineGuestRepository implements OnlineGuestRepositoryInterface
{
    public function countOnline(): int
    {
        return $this->onlineQuery()->count();
    }

    public function countUserAgentsByIp(array $ips): array
    {
        $addresses = array_filter(array_map(ip2long(...), $ips), static fn (int|false $ip): bool => $ip !== false);
        if ($addresses === []) {
            return [];
        }

        // Compare the stored strings byte for byte, regardless of the database collation.
        $rows = $this->onlineQuery()->toBase()
            ->whereIn('ip', $addresses)
            ->whereRaw('LENGTH(browser) > 0')
            ->groupBy('ip')
            ->selectRaw('ip, COUNT(DISTINCT HEX(browser)) AS user_agent_count')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[long2ip((int) $row->ip)] = (int) $row->user_agent_count;
        }

        return $counts;
    }

    public function getOnline(int $limit, int $offset): Collection
    {
        return $this->onlineQuery()
            ->orderBy('lastdate', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get();
    }

    /** @return Builder<GuestSession> */
    private function onlineQuery(): Builder
    {
        return GuestSession::query()->where('lastdate', '>', time() - 300);
    }
}
