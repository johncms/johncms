<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Creating a section and changing it lead to the section, which says what was done.
 */
final class LibrarySectionFormTest extends FunctionalTestCase
{
    public function testASectionIsCreatedAtTheEndOfItsParent(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'slug' => 'folder', 'dir' => 1]);
        Fixture::insert('library_cats', ['name' => 'First', 'parent' => $folder, 'pos' => 4]);

        $sent = $this->postForm('/library/section/create?id=' . $folder, ['name' => 'Second', 'dir' => '0', 'user_add' => '1'], $moderator);

        $row = Capsule::table('library_cats')->where('name', 'Second')->first();
        self::assertSame($folder, (int) $row->parent);
        self::assertSame(5, (int) $row->pos);
        self::assertSame(1, (int) $row->user_add);
        self::assertStringStartsWith('/library/folder/', (string) $sent->headers->get('Location'));
        self::assertStringContainsString('data-toast="success"', (string) $this->handleRequest((string) $sent->headers->get('Location'), cookies: $this->actingAs($moderator))->getContent());
    }

    public function testAnEmptyNameIsSentBack(): void
    {
        $page = (string) $this->postForm('/library/section/create', ['name' => '', 'description' => 'Kept'], FunctionalUserFactory::createSupervisor())->getContent();

        self::assertStringContainsString('id="section-name-errors"', $page);
        self::assertStringContainsString('Kept', $page);
        self::assertSame(0, Capsule::table('library_cats')->count());
    }

    public function testASectionMovesToTheTopButNotUnderItself(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $folder, 'dir' => 1]);
        $section = Fixture::insert('library_cats', ['name' => 'Moved', 'parent' => $child]);

        $this->postForm('/library/section/' . $folder . '/edit', ['name' => 'Folder', 'parent' => $child], $moderator);
        self::assertSame(0, (int) Capsule::table('library_cats')->where('id', $folder)->value('parent'));

        $this->postForm('/library/section/' . $section . '/edit', ['name' => 'Moved', 'parent' => '0'], $moderator);
        self::assertSame(0, (int) Capsule::table('library_cats')->where('id', $section)->value('parent'));
    }

    public function testWhatASectionHoldsStaysWhileItHoldsSomething(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf']);
        Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);

        $this->postForm('/library/section/' . $section . '/edit', ['name' => 'Shelf', 'parent' => '0', 'dir' => '1'], $moderator);

        self::assertSame(0, (int) Capsule::table('library_cats')->where('id', $section)->value('dir'));
    }
}
