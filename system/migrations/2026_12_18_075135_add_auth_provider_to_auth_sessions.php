<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * The service a session was opened through, such as github. Empty for every other way in — a
     * password, a registration that signs in at once, an administrator browsing as the user.
     */
    public function up(): void
    {
        $this->schema->alter('auth_sessions', static function (TableDefinition $table): void {
            $table->string('auth_provider', 32)->nullable();
        });
    }

    public function down(): void
    {
        $this->schema->alter('auth_sessions', static function (TableDefinition $table): void {
            $table->dropColumn('auth_provider');
        });
    }
};
