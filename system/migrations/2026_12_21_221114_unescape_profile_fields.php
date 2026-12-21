<?php

/**
 * The profile form used to store what it was given escaped, and the page escaped it once more: a
 * quote in a status read as "&#039;". The fields hold the text itself now.
 */

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;

return new class extends Migration {
    private const array FIELDS = ['imname', 'live', 'about', 'mibile', 'skype', 'jabber', 'www', 'status'];
    private const int CHUNK = 500;

    /** Every save of the form escaped the text once more; more rounds than this are no accident. */
    private const int ROUNDS = 10;

    public function useTransaction(): bool
    {
        return true;
    }

    public function up(): void
    {
        $columns = implode(', ', self::FIELDS);
        $escaped = implode(' OR ', array_map(static fn(string $field): string => $field . " LIKE '%&%;%'", self::FIELDS));
        $lastId = 0;

        do {
            $rows = $this->db->select(
                'SELECT id, ' . $columns . ' FROM users WHERE id > ? AND (' . $escaped . ') ORDER BY id LIMIT ' . self::CHUNK,
                [$lastId]
            );

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $changed = [];
                foreach (self::FIELDS as $field) {
                    $text = $this->unescape((string) $row[$field]);
                    if ($text !== (string) $row[$field]) {
                        $changed[$field] = $text;
                    }
                }
                if ($changed !== []) {
                    $this->db->execute(
                        'UPDATE users SET ' . implode(' = ?, ', array_keys($changed)) . ' = ? WHERE id = ?',
                        [...array_values($changed), $lastId]
                    );
                }
            }
        } while (count($rows) === self::CHUNK);
    }

    private function unescape(string $text): string
    {
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $plain = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($plain === $text) {
                break;
            }
            $text = $plain;
        }

        return $text;
    }
};
