<?php

/**
 * Traditional Chinese is zh-Hant now, not zh: the site writes Chinese in two scripts, and zh alone
 * is read as the simplified one by browsers, Carbon and the rest. The language a user picked is
 * kept in their serialized settings, where the code and its length are written out.
 *
 * The language of the site itself lives in config/autoload/system.local.php, which a migration
 * does not touch: the guide to the update says how to carry it over.
 */

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;

return new class extends Migration {
    private const string BEFORE = 's:3:"lng";s:2:"zh";';
    private const string AFTER = 's:3:"lng";s:7:"zh-Hant";';

    public function up(): void
    {
        $this->db->execute(
            'UPDATE users SET set_user = REPLACE(set_user, ?, ?) WHERE set_user LIKE ?',
            [self::BEFORE, self::AFTER, '%' . self::BEFORE . '%']
        );
    }

    public function down(): void
    {
        $this->db->execute(
            'UPDATE users SET set_user = REPLACE(set_user, ?, ?) WHERE set_user LIKE ?',
            [self::AFTER, self::BEFORE, '%' . self::AFTER . '%']
        );
    }

    public function useTransaction(): bool
    {
        return true;
    }
};
