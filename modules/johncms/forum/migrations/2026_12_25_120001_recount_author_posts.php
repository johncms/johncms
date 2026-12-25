<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;

return new class extends Migration {
    private const int CHUNK = 500;

    /**
     * users.postforum becomes the number of the posts readers see. It used to miss the posts that
     * went with their topic or were hidden several at once, and grew above the truth for years.
     *
     * Counting again changes nothing, so an interrupted run simply starts over.
     */
    public function up(): void
    {
        $lastId = 0;

        do {
            $rows = $this->db->select('SELECT id FROM users WHERE id > ? ORDER BY id LIMIT ' . self::CHUNK, [$lastId]);
            if ($rows === []) {
                return;
            }

            $firstId = (int) $rows[0]['id'];
            $lastId = (int) $rows[count($rows) - 1]['id'];
            $this->db->execute(
                'UPDATE users SET postforum = (
                    SELECT COUNT(*)
                    FROM forum_messages
                    INNER JOIN forum_topic ON forum_topic.id = forum_messages.topic_id
                    WHERE forum_messages.user_id = users.id
                        AND (forum_messages.deleted IS NULL OR forum_messages.deleted <> 1)
                        AND (forum_topic.deleted IS NULL OR forum_topic.deleted <> 1)
                ) WHERE id BETWEEN ? AND ?',
                [$firstId, $lastId]
            );
        } while (count($rows) === self::CHUNK);
    }
};
