<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\System\Users;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Environment;
use Johncms\Users\User;
use Psr\Container\ContainerInterface;

class UserStat
{
    /**
     * @var \PDO
     */
    private $db;

    /**
     * @var Environment
     */
    private $env;

    /**
     * @var User
     */
    private $user;

    /**
     * @var array
     */
    private $config;

    /**
     * @param bool $activityOnly An action taken in the background of a page, not a visit of
     *     another one: the visitor is still online, but where they are stays as it was.
     */
    public function __construct(ContainerInterface $container, bool $activityOnly = false)
    {
        $this->db = $container->get(\PDO::class);
        $this->env = $container->get(Environment::class);
        $this->user = $container->get(CurrentUser::class)->user();
        $this->config = config();

        if ($activityOnly) {
            $this->touch();
        } elseif ($this->user->isValid()) {
            $this->processUser();
        } else {
            $this->processGuest();
        }
    }

    /**
     * Only the time of the last activity moves; a session over by now starts again. The session
     * is set before the time: MySQL reads the columns a statement has already changed.
     */
    private function touch(): void
    {
        if ($this->user->isValid()) {
            $update = $this->db->prepare(
                'UPDATE `users` SET `sestime` = CASE WHEN `lastdate` < ? THEN ? ELSE `sestime` END, `lastdate` = ? WHERE `id` = ?'
            );
            $update->execute([time() - 300, time(), time(), $this->user->id]);

            return;
        }

        $update = $this->db->prepare(
            'UPDATE `cms_sessions` SET `sestime` = CASE WHEN `lastdate` < ? THEN ? ELSE `sestime` END, `lastdate` = ? WHERE `session_id` = ?'
        );
        $update->execute([time() - 300, time(), time(), $this->guestSession()]);
    }

    private function guestSession(): string
    {
        return md5($this->env->getIp() . $this->env->getIpViaProxy() . $this->env->getUserAgent());
    }

    private function processUser(): void
    {
        $place = $this->determinePlace();

        if ($this->user->lastdate < (time() - 300)) {
            $sestime = time();
            $movings = 1;
        } else {
            $sestime = $this->user->sestime;
            $movings = $this->user->place != $place
                ? $this->user->movings + 1
                : $this->user->movings;
        }

        $karma_time = $this->user->karma_time;
        if (
            ! $this->user->karma_off &&
            $this->config['johncms']['karma']['on'] &&
            $this->user->karma_time <= (time() - 86400)
        ) {
            $karma_time = time();
        }

        $update = $this->db->prepare(
            'UPDATE `users` SET
            `lastdate` = ?,
            `sestime`  = ?,
            `movings`  = ?,
            `place` = ?,
            `browser` = ?,
            `karma_time` = ?
            WHERE `id` = ?'
        );
        $update->execute(
            [
                time(),
                $sestime,
                $movings,
                $place,
                $this->env->getUserAgent(),
                $karma_time,
                $this->user->id,
            ]
        );
    }

    private function processGuest(): void
    {
        $place = $this->determinePlace();
        $session = $this->guestSession();

        $stmt = $this->db->prepare('SELECT * FROM `cms_sessions` WHERE `session_id` = ?');
        $stmt->execute([$session]);

        if ($stmt->rowCount()) {
            // Если есть в базе, то обновляем данные
            $res = $stmt->fetch();

            if ($res['sestime'] < (time() - 300)) {
                $res['sestime'] = time();
                $res['views'] = 0;
                $movings = 1;
            } else {
                $movings = $res['place'] != $place
                    ? $res['movings'] + 1
                    : $res['movings'];
            }

            $update = $this->db->prepare(
                'UPDATE `cms_sessions` SET
                `sestime`  = ?,
                `lastdate` = ?,
                `place`    = ?,
                `views`    = ?,
                `movings`  = ?
                WHERE `session_id` = ?'
            );
            $update->execute(
                [
                    $res['sestime'],
                    time(),
                    $place,
                    $res['views'] + 1,
                    $movings,
                    $session,
                ]
            );
        } else {
            // Если еще небыло в базе, то добавляем запись
            $insert = $this->db->prepare(
                'INSERT IGNORE INTO `cms_sessions` SET
                `session_id`   = ?,
                `ip`           = ?,
                `ip_via_proxy` = ?,
                `browser`      = ?,
                `lastdate`     = ?,
                `sestime`      = ?,
                `views`        = 1,
                `movings`      = 1,
                `place`        = ?'
            );
            $insert->execute(
                [
                    $session,
                    $this->env->getIp(),
                    $this->env->getIpViaProxy(),
                    $this->env->getUserAgent(),
                    time(),
                    time(),
                    $place,
                ]
            );
        }
    }

    private function determinePlace(): string
    {
        $uri = rawurldecode($_SERVER['REQUEST_URI'] ?? '');
        // Protocol-relative URIs like "//x.php" are parsed as host without path, so PHP_URL_PATH is null
        $uriPath = parse_url($uri, PHP_URL_PATH) ?: '';
        $path = trim(str_ireplace('index.php', '', $uriPath), '/');
        $act = $_GET['act'] ?? '';
        $type = $_GET['type'] ?? '';
        $id = $_GET['id'] ?? '';
        $query = [];

        if (! empty($act)) {
            $query[] = 'act=' . substr($act, 0, 15);
        }

        if (! empty($type)) {
            $query[] = 'type=' . substr($type, 0, 15);
        }

        if (! empty($id)) {
            $query[] = 'id=' . abs((int) $id);
        }

        return '/' . $path . (! empty($query) ? '?' . implode('&', $query) : '');
    }
}
