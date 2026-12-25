<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * Counts the visible posts of an author without reading the posts themselves.
     *
     * A site upgraded from 9.x has an index of the author alone. The new one covers it, and with
     * both there the database prefers the short one and reads every post, so that one goes.
     */
    public function up(): void
    {
        $legacy = $this->schema->hasIndex('forum_messages', 'user_id');

        $this->schema->alter('forum_messages', static function (TableDefinition $table) use ($legacy): void {
            $table->index(['user_id', 'deleted', 'topic_id'], 'forum_messages_author');
            if ($legacy) {
                $table->dropIndex('user_id');
            }
        });
    }

    public function down(): void
    {
        $this->schema->alter('forum_messages', static function (TableDefinition $table): void {
            $table->dropIndex('forum_messages_author');
        });
    }
};
