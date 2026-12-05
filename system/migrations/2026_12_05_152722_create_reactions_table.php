<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * The reactions members put on the objects of the modules: a post of the forum, a comment.
     *
     * One reaction of a member on an object, the code of a smiley. The subject is a key and an id,
     * with no foreign key: the core does not know the tables of the modules. The numbers under an
     * object are counted from these rows by the index of the subject.
     */
    public function up(): void
    {
        $this->schema->create('reactions', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->string('subject_type', 32);
            $table->integer('subject_id')->unsigned();
            $table->integer('user_id')->unsigned()->index();
            $table->string('reaction', 64);
            $table->dateTime('created_at');
            $table->unique(['subject_type', 'subject_id', 'user_id'], 'reactions_subject_user');
            $table->index(['subject_type', 'subject_id', 'reaction', 'created_at'], 'reactions_subject_reaction');
        });
    }

    public function down(): void
    {
        $this->schema->dropIfExists('reactions');
    }
};
