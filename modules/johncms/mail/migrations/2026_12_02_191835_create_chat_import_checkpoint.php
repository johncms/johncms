<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->create('mail_import_checkpoint', static function (TableDefinition $table): void {
            $table->integer('id')->unsigned();
            $table->integer('last_legacy_time')->unsigned();
            $table->integer('last_legacy_id')->unsigned();
            $table->text('report');
            $table->primary('id');
        });
    }
};
