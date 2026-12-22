<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * The posts of the BBCode times linked through /redirect/?url=; the migration makes the links direct.
 */
final class ForumRedirectLinksMigrationTest extends FunctionalTestCase
{
    public function testTheLinksBecomeDirectAndTheRestOfThePostStays(): void
    {
        $cases = [
            '<p>A <a href="https://old.test/redirect/?url=http%3A%2F%2Fexample.org%2F%3Fa%3D1%26b%3D2">x</a> B <a href="/redirect/?url=https%3A%2F%2Fexample.org">y</a></p>'
                => '<p>A <a href="http://example.org/?a=1&amp;b=2">x</a> B <a href="https://example.org">y</a></p>',
            '<a href="https://old.test/redirect/?url=http%3A%2F%2Fexample.org%2F%3Fa%3D1%26amp%3Bb%3D2">x</a>' => '<a href="http://example.org/?a=1&amp;b=2">x</a>',
            '<a href="https://old.test/redirect/?url=http%3A%2F%2Fexample.org%2F%3Fq%3D%25D0%25BE">x</a>'      => '<a href="http://example.org/?q=%D0%BE">x</a>',
            '<a href="https://old.test/redirect/?url=http%3A%2F%2Fexample.org%2F%EE%E1">x</a>'                 => '<a href="http://example.org/%EE%E1">x</a>',
            '<a href="https://old.test/redirect/?url=http%3A%2F%2Fexample.org%2F%22onclick%3D%27a%27">x</a>'   => '<a href="http://example.org/%22onclick=&#039;a&#039;">x</a>',
            '<a href="https://old.test/redirect/?url=javascript%3A%2F%2Fa%250Aalert(1)">x</a>'                 => null,
            '<p>Written as text: /redirect/?url=https%3A%2F%2Fexample.org</p>'                                 => null,
            '<a href="https://example.org/?to=/redirect/?url=https%3A%2F%2Fexample.org">x</a>'                 => null,
        ];
        $ids = [];
        foreach (array_keys($cases) as $text) {
            $ids[$text] = Fixture::insert('forum_messages', ['text' => $text]);
        }

        $migration = require ROOT_PATH . 'modules/johncms/forum/migrations/2026_12_22_185225_unwrap_redirect_links.php';
        $migration->bind($this->container()->get(SchemaInterface::class), $this->container()->get(ConnectionInterface::class));
        $migration->up();
        $migration->up();

        foreach ($cases as $before => $after) {
            self::assertSame($after ?? $before, Capsule::table('forum_messages')->where('id', $ids[$before])->value('text'));
        }
    }
}
