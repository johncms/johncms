<?php

declare(strict_types=1);

namespace Tests\Functional\Language;

use Johncms\Database\ConnectionInterface;
use Johncms\Database\Migrations\Migration;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * Traditional Chinese was zh and is zh-Hant: a user who picked it keeps it, nobody else is touched.
 */
final class TraditionalChineseCodeTest extends FunctionalTestCase
{
    public function testTheLanguageAUserPickedIsCarriedOver(): void
    {
        $chinese = FunctionalUserFactory::create(['set_user' => serialize(['lng' => 'zh', 'timeshift' => 3])]);
        $russian = FunctionalUserFactory::create(['set_user' => serialize(['lng' => 'ru'])]);

        $this->migration()->up();

        self::assertSame('zh-Hant', User::query()->findOrFail($chinese->id)->set_user->lng);
        self::assertSame(3, User::query()->findOrFail($chinese->id)->set_user->timeshift);
        self::assertSame('ru', User::query()->findOrFail($russian->id)->set_user->lng);

        $this->migration()->down();

        self::assertSame('zh', User::query()->findOrFail($chinese->id)->set_user->lng);
    }

    private function migration(): Migration
    {
        /** @var Migration $migration */
        $migration = require ROOT_PATH . 'system/migrations/2026_12_18_133023_rename_traditional_chinese_to_zh_hant.php';
        $migration->bind($this->container()->get(SchemaInterface::class), $this->container()->get(ConnectionInterface::class));

        return $migration;
    }
}
