<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A section is deleted by one form that asks first: an empty one at once, one with contents after
 * saying where they go. Opening an address deletes nothing.
 */
final class LibrarySectionDeletionTest extends FunctionalTestCase
{
    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moderator = FunctionalUserFactory::createSupervisor();
    }

    public function testAnEmptySectionIsDeletedOnlyByAConfirmedForm(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Empty']);

        $this->handleRequest('/library/section/' . $section . '/delete?yes', cookies: $this->actingAs($this->moderator));
        self::assertTrue(Capsule::table('library_cats')->where('id', $section)->exists(), 'Opening the address deletes nothing.');
        self::assertSame(409, $this->postForm('/library/section/' . $section . '/delete', [], $this->moderator)->getStatusCode());

        $deleted = $this->postForm('/library/section/' . $section . '/delete', ['confirmed' => '1'], $this->moderator);

        self::assertSame('/library/', $deleted->headers->get('Location'));
        self::assertFalse(Capsule::table('library_cats')->where('id', $section)->exists());
    }

    public function testTheArticlesOfADeletedSectionMoveIntoAnother(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Old']);
        $target = Fixture::insert('library_cats', ['name' => 'New']);
        $article = $this->article($section);

        $this->postForm('/library/section/' . $section . '/delete', ['confirmed' => '1', 'mode' => 'move', 'move' => $target], $this->moderator);

        self::assertFalse(Capsule::table('library_cats')->where('id', $section)->exists());
        self::assertSame($target, (int) Capsule::table('library_texts')->where('id', $article)->value('cat_id'));
    }

    public function testASectionIsNotMovedIntoOneUnderIt(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Top', 'slug' => 'top', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $section, 'dir' => 1]);

        $refused = $this->postForm('/library/section/' . $section . '/delete', ['confirmed' => '1', 'mode' => 'move', 'move' => $child], $this->moderator);

        self::assertSame('/library/top/', $refused->headers->get('Location'));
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

        $this->postForm('/library/section/' . $section . '/delete', ['confirmed' => '1', 'mode' => 'all'], $this->moderator);

        self::assertSame(0, Capsule::table('library_cats')->whereIn('id', [$section, $child, $grandchild])->count());
        self::assertFalse(Capsule::table('library_texts')->where('id', $article)->exists());
        self::assertFalse(Capsule::table('library_tags')->where('lib_text_id', $article)->exists());
        self::assertTrue(Capsule::table('library_texts')->where('id', $kept)->exists());
    }

    public function testASectionHoldingOnlySectionsIsDeletedWithThem(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Top', 'dir' => 1]);
        $child = Fixture::insert('library_cats', ['name' => 'Child', 'parent' => $section]);

        $this->postForm('/library/section/' . $section . '/delete', ['confirmed' => '1', 'mode' => 'all'], $this->moderator);

        self::assertSame(0, Capsule::table('library_cats')->whereIn('id', [$section, $child])->count());
    }

    public function testTheDialogOffersTheSectionsOfTheSameKind(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Old shelf', 'slug' => 'old-shelf']);
        Fixture::insert('library_cats', ['name' => 'Other shelf']);
        Fixture::insert('library_cats', ['name' => 'A folder', 'dir' => 1]);
        $this->article($section);

        $page = (string) $this->handleRequest('/library/', cookies: $this->actingAs($this->moderator))->getContent();

        self::assertStringContainsString('<template id="library-delete-' . $section . '">', $page);
        self::assertMatchesRegularExpression('#<option value="\d+">Other shelf</option>#', $page);
        self::assertStringNotContainsString('>A folder</option>', $page);
    }

    private function article(int $section): int
    {
        return Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);
    }
}
