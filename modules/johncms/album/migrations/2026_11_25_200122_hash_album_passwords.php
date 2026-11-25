<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        $this->db->execute('UPDATE cms_album_cat SET password = NULL WHERE access IS NULL OR access <> 2');

        $lastId = 0;
        do {
            $rows = $this->db->select(
                "SELECT id, password FROM cms_album_cat WHERE id > ? AND access = 2 AND password <> '' ORDER BY id LIMIT 100",
                [$lastId]
            );
            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $password = (string) $row['password'];
                if (password_get_info($password)['algo'] !== null) {
                    continue;
                }

                $this->db->execute(
                    'UPDATE cms_album_cat SET password = ? WHERE id = ? AND access = 2 AND password = ?',
                    [password_hash($password, PASSWORD_DEFAULT), $lastId, $password]
                );
            }
        } while (count($rows) === 100);
    }
};
