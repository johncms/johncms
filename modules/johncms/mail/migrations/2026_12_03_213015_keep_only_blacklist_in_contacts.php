<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\TableDefinition;

return new class extends Migration {
    /**
     * The mail no longer has contacts: whom a user talks to is the list of their conversations.
     * `cms_contact` keeps only the blacklist, which the core also reads.
     *
     * On a site coming from 9.x the contacts were rows with `ban` = 0, made by every letter sent and
     * by the profile button; the update hook of the module turns that correspondence into
     * conversations, so nothing it needs is lost here. The flags `type`, `friends` and `man` were never set by 10.x.
     *
     * There is no way back: the deleted rows are gone. Restore the backup taken before the upgrade.
     */
    public function up(): void
    {
        $this->db->execute('DELETE FROM cms_contact WHERE ban <> 1');

        $this->schema->alter('cms_contact', static function (TableDefinition $table): void {
            $table->dropColumn('type', 'friends', 'man');
        });
    }
};
