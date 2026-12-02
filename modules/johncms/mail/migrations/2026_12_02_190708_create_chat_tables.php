<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\ReferentialAction;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->create('mail_dialogs', static function (TableDefinition $table): void {
            $table->bigIncrements('id');
            $table->integer('first_user_id')->unsigned();
            $table->integer('second_user_id')->unsigned();
            $table->unique(['first_user_id', 'second_user_id']);
        });

        $this->schema->create('mail_dialog_members', static function (TableDefinition $table): void {
            $table->bigInteger('dialog_id')->unsigned();
            $table->integer('user_id')->unsigned();
            $table->bigInteger('last_read_message_id')->unsigned()->nullable();
            $table->bigInteger('cleared_through_message_id')->unsigned()->nullable();
            $table->primary(['dialog_id', 'user_id']);
            $table->index(['user_id', 'dialog_id']);
            $table->foreign('dialog_id')->on('mail_dialogs')->onDelete(ReferentialAction::Cascade);
        });

        $this->schema->create('mail_messages', static function (TableDefinition $table): void {
            $table->bigIncrements('id');
            $table->bigInteger('dialog_id')->unsigned();
            $table->integer('author_id')->unsigned();
            $table->text('text');
            $table->bigInteger('sent_at')->unsigned();
            $table->bigInteger('edited_at')->unsigned()->nullable();
            $table->bigInteger('deleted_at')->unsigned()->nullable();
            $table->bigInteger('file_id')->unsigned()->nullable();
            $table->integer('download_count')->unsigned()->default(0);
            $table->integer('legacy_id')->unsigned()->nullable()->unique();
            $table->index(['dialog_id', 'id']);
            $table->foreign('dialog_id')->on('mail_dialogs')->onDelete(ReferentialAction::Cascade);
        });

        $this->schema->create('mail_hidden_messages', static function (TableDefinition $table): void {
            $table->bigInteger('message_id')->unsigned();
            $table->integer('user_id')->unsigned();
            $table->primary(['message_id', 'user_id']);
            $table->foreign('message_id')->on('mail_messages')->onDelete(ReferentialAction::Cascade);
        });
    }
};
