<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A section moves one place among those beside it by a form; opening an address moves nothing.
 */
final class LibrarySectionOrderTest extends FunctionalTestCase
{
    public function testASectionMovesUpByAForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $parent = Fixture::insert('library_cats', ['name' => 'Top', 'slug' => 'top', 'dir' => 1]);
        $first = Fixture::insert('library_cats', ['name' => 'First', 'parent' => $parent, 'pos' => 7]);
        $second = Fixture::insert('library_cats', ['name' => 'Second', 'parent' => $parent, 'pos' => 7]);

        self::assertSame(404, $this->handleRequest('/library/section/' . $second . '/move', cookies: $this->actingAs($moderator))->getStatusCode());

        $moved = $this->postForm('/admin/library/sections/' . $second . '/order', ['direction' => 'up'], $moderator);

        self::assertSame('/admin/library/sections', $moved->headers->get('Location'));
        self::assertSame([$second, $first], array_map('intval', Capsule::table('library_cats')->where('parent', $parent)->orderBy('pos')->pluck('id')->all()));
    }

    public function testOnlyAModeratorMovesASection(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Only']);

        self::assertSame(403, $this->postForm('/admin/library/sections/' . $section . '/order', ['direction' => 'up'], FunctionalUserFactory::create())->getStatusCode());
    }
}
