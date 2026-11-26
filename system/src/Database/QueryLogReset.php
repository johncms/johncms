<?php

declare(strict_types=1);

namespace Johncms\Database;

use Illuminate\Database\Capsule\Manager as Capsule;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Empties the query log between requests.
 *
 * With DEBUG on, every connection logs its queries for the developer panel of the page. Under FPM
 * the process ends with the page; in a worker, and in the functional suite, the same connection
 * serves request after request, and the log would grow with each of them: the panel would count
 * the queries of every earlier page, and print them, slower each time.
 */
final readonly class QueryLogReset implements ResetInterface
{
    public function __construct(
        private Capsule $capsule,
    ) {
    }

    public function reset(): void
    {
        // Only the connections already open: a request that never queries opens none here.
        foreach ($this->capsule->getDatabaseManager()->getConnections() as $connection) {
            $connection->flushQueryLog();
        }
    }
}
