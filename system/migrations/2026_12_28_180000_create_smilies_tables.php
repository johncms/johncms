<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->create('smiley_sets', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->json('names')->comment('The name by the code of the language');
            $table->integer('sort')->unsigned()->default(0)->index();
            $table->boolean('staff')->default(false)->comment('Only the staff may use it');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $this->schema->create('smilies', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->integer('set_id')->unsigned()->index();
            $table->string('path')->comment('Path of the picture on the default disk');
            $table->boolean('active')->default(true)->comment('A hidden smiley is still drawn in the texts');
            $table->timestamps();
        });

        $this->schema->create('smiley_codes', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->integer('smiley_id')->unsigned()->index();
            $table->string('code', 50);
            // The column compares without the case, and :D is not :d.
            $table->char('hash', 40)->unique()->comment('SHA-1 of the code');
            $table->boolean('main')->default(false)->comment('The code the editor inserts');
        });

        // What has been imported stays here after its set is deleted, so that an update of the
        // site does not bring it back.
        $this->schema->create('smiley_imports', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->string('source', 150)->unique();
            $table->dateTime('imported_at');
        });
    }

    public function down(): void
    {
        $this->schema->dropIfExists('smiley_imports');
        $this->schema->dropIfExists('smiley_codes');
        $this->schema->dropIfExists('smilies');
        $this->schema->dropIfExists('smiley_sets');
    }
};
