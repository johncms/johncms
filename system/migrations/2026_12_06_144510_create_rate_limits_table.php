<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * The counters of the rate limits: how many actions a key took in its current window. A row
     * is locked while a request takes from it, so two requests at once never both take the last
     * one. One row a key, reused when its window is over.
     */
    public function up(): void
    {
        $this->schema->create('rate_limits', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->string('key', 64)->unique();
            $table->integer('hits')->unsigned()->default(0);
            $table->integer('until')->unsigned()->default(0);
        });
    }

    public function down(): void
    {
        $this->schema->dropIfExists('rate_limits');
    }
};
