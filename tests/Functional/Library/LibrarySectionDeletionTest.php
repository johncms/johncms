<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A section is deleted from a dialog of the panel: an empty one at once, one with contents after
 * saying where they go. Opening the dialog deletes nothing.
 */
final class LibrarySectionDeletionTest extends FunctionalTestCase
{
    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = FunctionalUserFactory::createSupervisor();
    }

    public function testAnEmptySectionIsDeletedAtOnce(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Empty']);

        $this->handleRequest('/admin/library/sections/' . $section . '/delete', cookies: $this->actingAs($this->moderator));
        self::assertTrue(Capsule::table('library_cats')->where('id', $section)->exists(), 'The dialog deletes nothing.');

        $deleted = $this->postForm('/admin/library/sections/' . $section . '/delete', [], $this->moderator);

        self::assertSame('/admin/library/sections', $deleted->headers->get('Location'));
        self::assertFalse(Capsule::table('library_cats')->where('id', $section)->exists());
    }

    public function testTheArticlesOfADeletedSectionMoveIntoAnother(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Old']);
        $target = Fixture::insert('library_cats', ['name' => 'New']);
        $article = $this->article($section);

        $this->postForm('/admin/library/sections/' . $section . '/delete', ['mode' => 'move', 'move' => $target], $this->moderator);

        self::assertFalse(Capsule::table('library_cats')->where('id', $section)->exists());
        self::assertSame($target, (int) Capsule::table('library_texts')->where('id', $article)->value('cat_id'));
    }

    /** Two sections of one place never share an address: the one that arrives gets a number. */
    public function testASubsectionWhoseAddressIsTakenMovesUnderANumberedOne(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Old', 'slug' => 'old', 'dir' => 1]);
        $target = Fixture::insert('library_cats', ['name' => 'New', 'slug' => 'new-place', 'dir' => 1]);
        $moved = Fixture::insert('library_cats', ['name' => 'PHP', 'slug' => 'php', 'parent' => $section]);
        Fixture::insert('library_cats', ['name' => 'PHP', 'slug' => 'php', 'parent' => $target, 'pos' => 3]);

        $this->postForm('/admin/library/sections/' . $section . '/delete', ['mode' => 'move', 'move' => $target], $this->moderator);

        $row = Capsule::table('library_cats')->where('id', $moved)->first();
        self::assertSame($target, (int) $row->parent);
        self::assertSame('php-2', $row->slug);
        self::assertSame(4, (int) $row->pos);
    }

    public function testAMemberDeletesNothing(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Kept']);

        self::assertSame(403, $this->postForm('/admin/library/sections/' . $section . '/delete', [], FunctionalUserFactory::create())->getStatusCode());
        self::assertTrue(Capsule::table('library_cats')->where('id', $section)->exists());
    }

    public function testASectionIsNotMovedIntoOneUnderIt(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Top', 'slug' => 'top', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $section, 'dir' => 1]);

        $refused = $this->postForm('/admin/library/sections/' . $section . '/delete', ['mode' => 'move', 'move' => $child], $this->moderator);

        self::assertSame(200, $refused->getStatusCode());
        self::assertStringContainsString('alert-danger', (string) $refused->getContent());
        self::assertTrue(Capsule::table('library_cats')->where('id', $section)->exists());
    }

    public function testASectionIsDeletedWithEverythingUnderIt(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Top', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $section, 'dir' => 1]);
        $grandchild = Fixture::insert('library_cats', ['name' => 'Shelf', 'parent' => $child]);
        $article = $this->article($grandchild);
        Fixture::insert('library_tags', ['lib_text_id' => $article, 'tag_name' => 'tag']);
        $kept = $this->article(Fixture::insert('library_cats', ['name' => 'Elsewhere']));

        $this->postForm('/admin/library/sections/' . $section . '/delete', ['mode' => 'all'], $this->moderator);

        self::assertSame(0, Capsule::table('library_cats')->whereIn('id', [$section, $child, $grandchild])->count());
        self::assertFalse(Capsule::table('library_texts')->where('id', $article)->exists());
        self::assertFalse(Capsule::table('library_tags')->where('lib_text_id', $article)->exists());
        self::assertTrue(Capsule::table('library_texts')->where('id', $kept)->exists());
    }

    public function testASectionHoldingOnlySectionsIsDeletedWithThem(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Top', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $section]);

        $this->postForm('/admin/library/sections/' . $section . '/delete', ['mode' => 'all'], $this->moderator);

        self::assertSame(0, Capsule::table('library_cats')->whereIn('id', [$section, $child])->count());
    }

    public function testTheDialogOffersTheSectionsOfTheSameKind(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Old shelf', 'slug' => 'old-shelf']);
        Fixture::insert('library_cats', ['name' => 'Other shelf']);
        Fixture::insert('library_cats', ['name' => 'A folder', 'dir' => 1]);
        $this->article($section);

        $page = (string) $this->handleRequest('/admin/library/sections/' . $section . '/delete', cookies: $this->actingAs($this->moderator))->getContent();

        self::assertMatchesRegularExpression('#<option value="\d+">Other shelf</option>#', $page);
        self::assertStringNotContainsString('>A folder</option>', $page);
    }

    private function article(int $section): int
    {
        return Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);
    }
}
