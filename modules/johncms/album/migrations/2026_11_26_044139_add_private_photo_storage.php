<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->alter('cms_album_files', static function (TableDefinition $table): void {
            $table->string('disk', 64)->nullable()->index('album_photos_disk');
            $table->integer('width')->unsigned()->nullable();
            $table->integer('height')->unsigned()->nullable();
        });
    }
};
