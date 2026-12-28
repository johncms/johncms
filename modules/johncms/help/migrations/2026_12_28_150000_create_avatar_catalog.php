<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->create('help_avatar_sets', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->json('names')->comment('The name by the code of the language');
            $table->integer('sort')->unsigned()->default(0)->index();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        $this->schema->create('help_avatars', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->integer('set_id')->unsigned()->index();
            $table->string('path')->comment('Path of the picture on the default disk');
            $table->timestamps();
        });

        // What has been imported stays here after its set is deleted, so that an update of the
        // site does not bring it back.
        $this->schema->create('help_avatar_imports', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->string('source', 150)->unique();
            $table->dateTime('imported_at');
        });
    }

    public function down(): void
    {
        $this->schema->dropIfExists('help_avatar_imports');
        $this->schema->dropIfExists('help_avatars');
        $this->schema->dropIfExists('help_avatar_sets');
    }
};
