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

use PDO;

class Hashtags
{
    private int $lib_id;

    private PDO $db;

    public function __construct(int $id = 0)
    {
        $this->lib_id = $id;
        $this->db = di(PDO::class);
    }

    public function getAllTagStats(string $tag): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT `library_texts`.`id`, `library_tags`.`lib_text_id` FROM `library_tags`'
            . ' JOIN `library_texts` ON `library_texts`.`id` = `library_tags`.`lib_text_id`'
            . ' WHERE `tag_name` = ? AND `library_texts`.`premod` = 1 AND `library_texts`.`active` = 1'
        );
        $stmt->execute([$tag]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

        return $ids !== [] ? $ids : null;
    }

    /**
     * The tags of the article as plain names, the way the edit form takes them.
     *
     * @return list<string>
     */
    public function getTagNames(): array
    {
        $stmt = $this->db->prepare('SELECT `tag_name` FROM `library_tags` WHERE `lib_text_id` = ?');
        $stmt->execute([$this->lib_id]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    public function addTags(array $tags): ?int
    {
        if (empty($tags)) {
            return null;
        }
        $stmt = $this->db->prepare('INSERT INTO `library_tags` (`lib_text_id`, `tag_name`) VALUES (?, ?)');
        foreach ($tags as $tag) {
            if (! $this->issetTag($this->validTag($tag))) {
                $stmt->execute([$this->lib_id, $this->validTag($tag)]);
            }
        }

        return $stmt->rowCount();
    }

    public function delTags(): int
    {
        $stmt = $this->db->prepare('DELETE FROM `library_tags` WHERE `lib_text_id` = ?');
        $stmt->execute([$this->lib_id]);

        return $stmt->rowCount();
    }

    public function issetTag(string $tag): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM `library_tags` WHERE `lib_text_id` = ? AND `tag_name` = ?');
        $stmt->execute([$this->lib_id, $tag]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function validTag(string $tag): string
    {
        return preg_replace(['/[^[:alnum:]]/ui', '/\s\s+/'], ' ', preg_quote(mb_strtolower($tag)));
    }
}
