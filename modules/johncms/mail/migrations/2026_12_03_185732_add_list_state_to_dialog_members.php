<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * What the list of conversations and the counters need, kept with each participant instead of
     * being worked out from the whole history on every request:
     *
     * - last_message_id: the latest message the participant can see, NULL when none; the list is
     *   ordered by it;
     * - unread_count: visible incoming messages after the read boundary;
     * - revision: grows on every change the participant has to see, so a poll can tell nothing
     *   changed without rendering anything.
     */
    public function up(): void
    {
        $this->schema->alter('mail_dialog_members', static function (TableDefinition $table): void {
            $table->bigInteger('last_message_id')->unsigned()->nullable();
            $table->integer('unread_count')->unsigned()->default(0);
            $table->bigInteger('revision')->unsigned()->default(0);
            $table->index(['user_id', 'last_message_id']);
        });

        $visible = 'message.dialog_id = member.dialog_id'
            . ' AND message.id > COALESCE(member.cleared_through_message_id, 0)'
            . ' AND NOT EXISTS (SELECT 1 FROM mail_hidden_messages hidden'
            . ' WHERE hidden.message_id = message.id AND hidden.user_id = member.user_id)';

        $this->db->execute(
            'UPDATE mail_dialog_members AS member SET'
            . ' last_message_id = (SELECT MAX(message.id) FROM mail_messages message WHERE ' . $visible . '),'
            . ' unread_count = (SELECT COUNT(*) FROM mail_messages message WHERE ' . $visible
            . ' AND message.author_id <> member.user_id AND message.deleted_at IS NULL'
            . ' AND message.id > COALESCE(member.last_read_message_id, 0))'
        );
    }

    public function down(): void
    {
        $this->schema->alter('mail_dialog_members', static function (TableDefinition $table): void {
            $table->dropIndex('mail_dialog_members_user_id_last_message_id_index');
            $table->dropColumn('last_message_id', 'unread_count', 'revision');
        });
    }
};
