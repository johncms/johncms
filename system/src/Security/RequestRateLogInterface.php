<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Security;

/**
 * Short-term log of site requests, with a five-minute activity window.
 *
 * It is what the "IP activity" page of the online module reports on. Addresses are passed and
 * returned in their textual form — how they are stored is the business of the implementation.
 */
interface RequestRateLogInterface
{
    /**
     * Records one request from the given address, with its User-Agent when available.
     * Media requests contribute to User-Agent counts but not to the page request rate.
     */
    public function record(string $ip, string $userAgent = '', bool $countForRate = true): void;

    /**
     * The addresses seen during the last five minutes, one entry per page request, so repeated
     * requests from the same address appear as many times as they were made.
     *
     * @return list<string>
     */
    public function recentAddresses(): array;

    /**
     * @param list<string> $ips
     * @return array<string, int> Distinct nonempty User-Agents from requests in the last five minutes.
     */
    public function recentUserAgentCounts(array $ips): array;

    /** @return list<string> Most recently seen distinct nonempty User-Agents for one address. */
    public function recentUserAgents(string $ip, int $limit): array;
}
