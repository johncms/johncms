<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->alter('cms_album_files', static function (TableDefinition $table): void {
            $table->dropIndex('access');
            $table->dropColumn('access');
        });
    }
};
