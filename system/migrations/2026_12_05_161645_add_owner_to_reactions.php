<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * Who wrote the object a reaction is put on, so a profile counts the reactions its member got
     * from the rows themselves: no counter to keep in step when a reaction, an object or an account
     * goes. Taken from the module when the reaction is put; the reactions put before have none.
     */
    public function up(): void
    {
        $this->schema->alter('reactions', static function (TableDefinition $table): void {
            $table->integer('owner_id')->unsigned()->nullable();
            $table->index(['owner_id', 'reaction'], 'reactions_owner');
        });
    }

    public function down(): void
    {
        $this->schema->alter('reactions', static function (TableDefinition $table): void {
            $table->dropIndex('reactions_owner');
            $table->dropColumn('owner_id');
        });
    }
};
