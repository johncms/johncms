<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Mail;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;
use Tests\Support\BootsInMemoryDatabase;
use Tests\Support\RunsMigrations;

/**
 * A site coming from 9.x carries contacts that the mail no longer has: the upgrade keeps only
 * whom each user blocked.
 */
final class KeepOnlyBlacklistMigrationTest extends TestCase
{
    use BootsInMemoryDatabase;
    use RunsMigrations;

    public function testTheContactsOf9xGoAndTheBlacklistStays(): void
    {
        $this->bootDatabase();
        $this->migrate('mail', 'initial_schema');
        Capsule::table('cms_contact')->insert([
            ['user_id' => 1, 'from_id' => 2, 'time' => 100, 'type' => 1, 'friends' => 0, 'ban' => 0, 'man' => 0],
            ['user_id' => 1, 'from_id' => 3, 'time' => 200, 'type' => 1, 'friends' => 1, 'ban' => 0, 'man' => 0],
            ['user_id' => 1, 'from_id' => 4, 'time' => 300, 'type' => 1, 'friends' => 0, 'ban' => 1, 'man' => 0],
            ['user_id' => 4, 'from_id' => 1, 'time' => 400, 'type' => 1, 'friends' => 1, 'ban' => 1, 'man' => 1],
        ]);

        $this->migrate('mail', 'keep_only_blacklist_in_contacts');

        self::assertSame(
            [
                ['user_id' => 1, 'from_id' => 4, 'time' => 300, 'ban' => 1],
                ['user_id' => 4, 'from_id' => 1, 'time' => 400, 'ban' => 1],
            ],
            array_map(
                static fn (object $row): array => array_map('intval', (array) $row),
                Capsule::table('cms_contact')->orderBy('user_id')->get(['user_id', 'from_id', 'time', 'ban'])->all(),
            ),
        );
        self::assertSame([], array_values(array_intersect(['type', 'friends', 'man'], Capsule::schema()->getColumnListing('cms_contact'))));
    }
}
