<?php

/**
 * Whether an article is shown stops being the same thing as whether a moderator has looked at it:
 * premod keeps the second, active takes the first. The default covers the articles already there,
 * so every one of them is seen by whoever saw it before.
 */

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->alter('library_texts', static function (TableDefinition $table): void {
            $table->boolean('active')->default(true);
        });
    }

    public function down(): void
    {
        $this->schema->alter('library_texts', static function (TableDefinition $table): void {
            $table->dropColumn('active');
        });
    }
};
