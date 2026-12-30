<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->alter('smilies', static function (TableDefinition $table): void {
            $table->string('still')->nullable()->comment('Path of the same picture without the motion');
        });
    }

    public function down(): void
    {
        $this->schema->alter('smilies', static function (TableDefinition $table): void {
            $table->dropColumn('still');
        });
    }
};
