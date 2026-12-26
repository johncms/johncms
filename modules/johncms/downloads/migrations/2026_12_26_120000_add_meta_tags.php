<?php

/**
 * The title and the description of a file and of a section for the search engines. Empty for what
 * is already there: its pages keep making their own.
 */

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    private const array TABLES = ['download__files', 'download__category'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            $this->schema->alter($name, static function (TableDefinition $table): void {
                $table->string('meta_title')->nullable();
                $table->text('meta_description')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            $this->schema->alter($name, static function (TableDefinition $table): void {
                $table->dropColumn('meta_title');
                $table->dropColumn('meta_description');
            });
        }
    }
};
