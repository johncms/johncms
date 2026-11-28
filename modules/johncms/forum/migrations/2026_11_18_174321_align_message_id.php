<?php

/**
 * A site upgraded from an older release may keep the post ID as a signed integer, while the
 * baseline creates it unsigned on a fresh site. A foreign key needs both sides of one type, so
 * the ID is brought to the baseline before the answers refer to it.
 */

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    public function up(): void
    {
        $this->schema->alter('forum_messages', static function (TableDefinition $table): void {
            $table->bigIncrements('id')->change();
        });
    }
};
