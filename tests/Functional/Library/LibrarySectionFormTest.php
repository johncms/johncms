<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A section of the library is created and changed on one form of the panel. Its address is made
 * from the title once and stays when the section is renamed.
 */
final class LibrarySectionFormTest extends FunctionalTestCase
{
    public function testASectionIsCreatedAtTheEndOfItsParent(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'slug' => 'folder', 'dir' => 1]);
        Fixture::insert('library_cats', ['name' => 'First', 'parent' => $folder, 'pos' => 4]);

        $sent = $this->postForm('/admin/library/sections/new', ['parent' => $folder, 'title' => 'Second', 'dir' => '0', 'user_add' => '1'], $moderator);

        $row = Capsule::table('library_cats')->where('name', 'Second')->first();
        self::assertSame($folder, (int) $row->parent);
        self::assertSame(5, (int) $row->pos);
        self::assertSame(1, (int) $row->user_add);
        self::assertSame('second', $row->slug);
        self::assertSame('/admin/library/sections/' . $row->id . '/edit', $sent->headers->get('Location'));
        self::assertStringContainsString(
            'Раздел «Second» создан',
            (string) $this->handleRequest((string) $sent->headers->get('Location'), cookies: $this->actingAs($moderator))->getContent()
        );
    }

    public function testAnEmptyNameIsSentBack(): void
    {
        $page = (string) $this->postForm('/admin/library/sections/new', ['parent' => '0', 'title' => '', 'description' => 'Kept'], FunctionalUserFactory::createSupervisor())->getContent();

        self::assertStringContainsString('is-invalid" id="section-title"', $page);
        self::assertStringContainsString('Kept', $page);
        self::assertSame(0, Capsule::table('library_cats')->count());
    }

    public function testTheTagsForTheSearchEnginesAreSavedClearedAndRefusedWhenTooLong(): void
    {
        $this->postForm('/admin/library/sections/new', ['parent' => '0', 'title' => 'Shelf', 'meta_title' => 'Free books', 'meta_description' => 'To read'], FunctionalUserFactory::createSupervisor());
        $section = (int) Capsule::table('library_cats')->max('id');
        $tags = static function () use ($section): array {
            $row = Capsule::table('library_cats')->where('id', $section)->first();

            return [$row->name, $row->meta_title, $row->meta_description];
        };
        self::assertSame(['Shelf', 'Free books', 'To read'], $tags());

        $refused = $this->save($section, ['title' => 'Shelf', 'slug' => 'shelf', 'meta_description' => str_repeat('a', 501)]);
        self::assertStringContainsString('is-invalid" id="meta-description"', $refused);
        self::assertSame(['Shelf', 'Free books', 'To read'], $tags());

        $this->save($section, ['title' => 'Shelf', 'slug' => 'shelf', 'meta_title' => '', 'meta_description' => '']);
        self::assertSame(['Shelf', null, null], $tags());
    }

    public function testASectionMovesToTheTopButNotUnderItself(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $folder, 'dir' => 1]);
        $section = Fixture::insert('library_cats', ['name' => 'Moved', 'parent' => $child]);

        $this->postForm('/admin/library/sections/' . $folder . '/edit', ['title' => 'Folder', 'parent' => $child], $moderator);
        self::assertSame(0, (int) Capsule::table('library_cats')->where('id', $folder)->value('parent'));

        $this->postForm('/admin/library/sections/' . $section . '/edit', ['title' => 'Moved', 'parent' => '0'], $moderator);
        self::assertSame(0, (int) Capsule::table('library_cats')->where('id', $section)->value('parent'));
    }

    public function testWhatASectionHoldsStaysWhileItHoldsSomething(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf']);
        Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);

        $this->postForm('/admin/library/sections/' . $section . '/edit', ['title' => 'Shelf', 'parent' => '0', 'dir' => '1'], $moderator);

        self::assertSame(0, (int) Capsule::table('library_cats')->where('id', $section)->value('dir'));
    }

    public function testARenamedSectionKeepsItsAddress(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);

        $this->save($section, ['title' => 'Books', 'slug' => 'shelf']);
        self::assertSame(['Books', 'shelf'], $this->nameAndSlug($section));

        $this->save($section, ['title' => 'Books', 'slug' => 'My Books']);
        self::assertSame(['Books', 'my-books'], $this->nameAndSlug($section));

        $this->save($section, ['title' => 'Novels', 'slug' => '']);
        self::assertSame(['Novels', 'novels'], $this->nameAndSlug($section), 'An emptied address is made from the title.');
    }

    public function testAnAddressTakenOrReservedIsRefused(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Folder', 'slug' => 'folder', 'dir' => 1]);
        Fixture::insert('library_cats', ['name' => 'Taken', 'slug' => 'taken']);
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf']);
        $twin = Fixture::insert('library_cats', ['name' => 'Taken', 'slug' => 'taken', 'parent' => $folder]);

        self::assertStringContainsString('is-invalid" id="section-slug"', $this->save($section, ['title' => 'Shelf', 'slug' => 'taken']));
        self::assertStringContainsString('is-invalid" id="section-slug"', $this->save($section, ['title' => 'Shelf', 'slug' => 'search']));
        self::assertSame(['Shelf', 'shelf'], $this->nameAndSlug($section));

        // The address left as it was is taken in the new place.
        self::assertStringContainsString('is-invalid" id="section-slug"', $this->save($twin, ['title' => 'Taken', 'slug' => 'taken']));
        self::assertSame($folder, (int) Capsule::table('library_cats')->where('id', $twin)->value('parent'));

        // Only the top of the library shares its addresses with the pages of the library.
        $this->save($section, ['title' => 'Shelf', 'slug' => 'search', 'parent' => $folder]);
        self::assertSame(['Shelf', 'search'], $this->nameAndSlug($section));
    }

    public function testAReservedTitleGetsAnAddressOfItsOwn(): void
    {
        $this->postForm('/admin/library/sections/new', ['parent' => '0', 'title' => 'Search'], FunctionalUserFactory::createSupervisor());

        self::assertSame('search-section', Capsule::table('library_cats')->where('name', 'Search')->value('slug'));
    }

    public function testASectionOfArticlesIsNoParent(): void
    {
        $shelf = Fixture::insert('library_cats', ['name' => 'Shelf']);

        $page = (string) $this->postForm('/admin/library/sections/new', ['parent' => $shelf, 'title' => 'Inside'], FunctionalUserFactory::createSupervisor())->getContent();

        self::assertStringContainsString('is-invalid" id="section-parent"', $page);
        self::assertFalse(Capsule::table('library_cats')->where('name', 'Inside')->exists());
    }

    /** @param array<string, mixed> $fields */
    private function save(int $section, array $fields): string
    {
        return (string) $this->postForm(
            '/admin/library/sections/' . $section . '/edit',
            $fields + ['parent' => '0', 'slug_binding_present' => '1'],
            FunctionalUserFactory::createSupervisor()
        )->getContent();
    }

    /** @return array{0: string, 1: string} */
    private function nameAndSlug(int $section): array
    {
        $row = Capsule::table('library_cats')->where('id', $section)->first();

        return [$row->name, $row->slug];
    }
}
