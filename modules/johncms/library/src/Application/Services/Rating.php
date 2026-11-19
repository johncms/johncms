<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Services;

use Johncms\Auth\CurrentUser;
use PDO;

class Rating
{
    private PDO $db;

    private int $lib_id;

    public function __construct(int $id)
    {
        $this->db     = di(PDO::class);
        $this->lib_id = $id;
    }

    /**
     * Average score, rounded down to a half point — the granularity of the star images.
     */
    public function getRate(): float
    {
        $stmt = $this->db->prepare('SELECT AVG(`point`) FROM `cms_library_rating` WHERE `st_id` = ?');
        $stmt->execute([$this->lib_id]);

        return floor((float) $stmt->fetchColumn() * 2) / 2;
    }

    public function getVotesCount(): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM `cms_library_rating` WHERE `st_id` = ?');
        $stmt->execute([$this->lib_id]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * The score the current user gave, or -1 when they have not voted yet.
     */
    public function getUserVote(): int
    {
        $user = di(CurrentUser::class);

        $stmt = $this->db->prepare('SELECT `point` FROM `cms_library_rating` WHERE `user_id` = ? AND `st_id` = ? LIMIT 1');
        $stmt->execute([$user->id(), $this->lib_id]);
        $point = $stmt->fetchColumn();

        return $point === false ? -1 : (int) $point;
    }
}
