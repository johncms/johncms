<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->db->transaction(function (): void {
            $lastId = 0;
            do {
                $duplicates = $this->db->select(
                    'SELECT v.id, v.file_id, v.vote FROM cms_album_votes v WHERE v.id > ?'
                    . ' AND EXISTS (SELECT 1 FROM cms_album_votes first_vote WHERE first_vote.user_id = v.user_id'
                    . ' AND first_vote.file_id = v.file_id AND first_vote.id < v.id) ORDER BY v.id LIMIT 500',
                    [$lastId]
                );
                foreach ($duplicates as $duplicate) {
                    $lastId = (int) $duplicate['id'];
                    $this->db->execute('DELETE FROM cms_album_votes WHERE id = ?', [$lastId]);
                    $column = match ((int) $duplicate['vote']) {
                        1       => 'vote_plus',
                        -1      => 'vote_minus',
                        default => null,
                    };
                    if ($column !== null) {
                        $this->db->execute(
                            "UPDATE cms_album_files SET $column = $column - 1 WHERE id = ? AND $column > 0",
                            [(int) $duplicate['file_id']]
                        );
                    }
                }
            } while (count($duplicates) === 500);
        });

        $this->schema->alter('cms_album_votes', static function (TableDefinition $table): void {
            $table->unique(['user_id', 'file_id'], 'album_votes_user_file_unique');
        });
    }
};
