<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * The permissions each built-in role has already been given by default. A default is handed
     * out once: a permission listed here and missing from role_permissions was revoked by the
     * site, and an update must not bring it back.
     */
    public function up(): void
    {
        $this->schema->create('role_default_grants', static function (TableDefinition $table): void {
            $table->increments('id');
            $table->integer('role_id')->unsigned();
            $table->string('permission', 128);
            $table->unique(['role_id', 'permission']);
        });
    }

    public function down(): void
    {
        $this->schema->dropIfExists('role_default_grants');
    }
};
