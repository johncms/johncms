<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * Where the account came from: the registration form, a service such as GitHub, the installer,
     * an API. Kept on the account itself because nothing else outlives it — the log of events is
     * pruned, and a link to a service is deleted when it is detached.
     *
     * Accounts made before this column have none, and none is guessed for them.
     */
    public function up(): void
    {
        $this->schema->alter('users', static function (TableDefinition $table): void {
            $table->string('registered_via', 64)->nullable();
        });
    }

    public function down(): void
    {
        $this->schema->alter('users', static function (TableDefinition $table): void {
            $table->dropColumn('registered_via');
        });
    }
};
