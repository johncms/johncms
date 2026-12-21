<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * What is done at once to the articles chosen in the list of the panel: the choice is shown to be
 * confirmed, then carried out, and the list opens again as it was.
 */
final class LibraryAdminBulkTest extends FunctionalTestCase
{
    private const string URL = '/admin/library/articles/bulk';
    private const string LIST = '/admin/library?status=awaiting&sort=title';

    private int $section;
    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->section = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);
        $this->supervisor = FunctionalUserFactory::createSupervisor();
    }

    public function testTheListOffersToChooseArticlesAndOnlyTheSectionsThatHoldThem(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Programming', 'slug' => 'programming', 'dir' => 1]);
        $article = $this->article('One', published: true);

        $page = $this->document($this->handleRequest('/admin/library', cookies: $this->actingAs($this->supervisor)));

        self::assertNotNull($page->querySelector('form#library-bulk-form[action="' . self::URL . '"]'));
        self::assertNotNull($page->querySelector('input[name="ids[]"][value="' . $article . '"][form="library-bulk-form"]'));
        foreach (['publish', 'unpublish', 'delete'] as $action) {
            self::assertNotNull($page->querySelector('[data-bulk-bar] [data-bulk-action="' . $action . '"]'), $action);
        }
        self::assertNotNull($page->querySelector('[data-bulk-bar] [data-bulk-target="' . $this->section . '"]'));
        self::assertNull($page->querySelector('[data-bulk-bar] [data-bulk-target="' . $folder . '"]'));
    }

    public function testTheChoiceIsConfirmedBeforeAnythingChanges(): void
    {
        $first = $this->article('Alpha', published: false);
        $second = $this->article('Beta', published: false);

        $response = $this->handleRequest(
            self::URL,
            'POST',
            $this->withCsrfToken(['bulk_action' => 'publish', 'ids' => [(string) $second, (string) $first, 'x', '999999'], 'back' => self::LIST]),
            server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
            cookies: $this->actingAs($this->supervisor),
        );
        $dialog = $this->document($response);
        $names = [];
        foreach ($dialog->querySelectorAll('.admin-bulk-names li') as $item) {
            // The title is the first text of the item; a badge follows it.
            $names[] = trim((string) $item->firstChild?->textContent);
        }

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNull($dialog->querySelector('.admin-page'), 'The modal gets the dialog alone.');
        self::assertSame(['Alpha', 'Beta'], $names, 'The articles that exist, by title.');
        self::assertNotNull($dialog->querySelector('input[name="confirmed"]'));
        self::assertSame(self::LIST, $dialog->querySelector('input[name="back"]')?->getAttribute('value'));
        self::assertSame(0, $this->value($first, 'premod'), 'Nothing is published yet.');
    }

    public function testArticlesArePublishedAndHiddenAndTheListOpensAsItWas(): void
    {
        $waiting = $this->article('Waiting', published: false);
        $published = $this->article('Published', published: true);
        $other = $this->article('Other', published: false);

        $response = $this->bulk('publish', [$waiting, $published], ['back' => self::LIST]);

        self::assertSame(self::LIST, $response->headers->get('Location'));
        self::assertSame([1, 1, 0], [$this->value($waiting, 'premod'), $this->value($published, 'premod'), $this->value($other, 'premod')]);

        $this->bulk('unpublish', [$waiting, $published]);

        self::assertSame([0, 0], [$this->value($waiting, 'active'), $this->value($published, 'active')]);
        self::assertSame([1, 1], [$this->value($waiting, 'premod'), $this->value($published, 'premod')], 'They do not go back to the queue.');

        $this->bulk('unpublish', [$other]);
        self::assertSame([1, 0], [$this->value($other, 'premod'), $this->value($other, 'active')], 'An article of the queue is declined.');

        $this->bulk('publish', [$waiting, $other]);
        self::assertSame([1, 1], [$this->value($waiting, 'active'), $this->value($other, 'active')]);
    }

    public function testAMovedArticleOpensAtItsNewAddressAndByTheOldLinks(): void
    {
        $target = Fixture::insert('library_cats', ['name' => 'Poetry', 'slug' => 'poetry']);
        $article = $this->article('Moved', published: true);

        $response = $this->bulk('move', [$article], ['target_section' => (string) $target, 'back' => 'https://example.com/']);

        self::assertSame('/admin/library', $response->headers->get('Location'), 'Nothing but the list is led back to.');
        self::assertSame($target, $this->value($article, 'cat_id'));
        foreach (['poetry', 'prose'] as $section) {
            $page = $this->handleRequest('/library/' . $section . '/moved-' . $article . '/', cookies: $this->actingAs($this->supervisor));

            self::assertSame(Response::HTTP_OK, $page->getStatusCode(), $section);
            self::assertStringEndsWith(
                '/library/poetry/moved-' . $article . '/',
                (string) $this->document($page)->querySelector('link[rel="canonical"]')?->getAttribute('href'),
                $section
            );
        }
    }

    public function testArticlesAreNotMovedIntoASectionOfSections(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Programming', 'slug' => 'programming', 'dir' => 1]);
        $article = $this->article('Kept', published: true);

        foreach ([$folder, $folder + 1000] as $target) {
            $this->assertRefused($this->bulk('move', [$article], ['target_section' => (string) $target]));
        }
        self::assertSame($this->section, $this->value($article, 'cat_id'));
    }

    public function testDeletedArticlesGoAndTheOthersStay(): void
    {
        $first = $this->article('First', published: true);
        $second = $this->article('Second', published: false);
        $kept = $this->article('Kept', published: true);
        Fixture::insert('library_tags', ['lib_text_id' => $first, 'tag_name' => 'one']);

        $this->bulk('delete', [$first, $second]);

        self::assertSame([$kept], LibraryText::query()->pluck('id')->all());
        self::assertFalse(Capsule::table('library_tags')->where('lib_text_id', $first)->exists());
    }

    public function testAChoiceThatCannotBeCarriedOutIsRefused(): void
    {
        $article = $this->article('Kept', published: true);

        $this->assertRefused($this->bulk('delete', []));
        $this->assertRefused($this->bulk('burn', [$article]));
        $this->assertRefused($this->bulk('delete', [$article + 1000]));
        $this->assertRefused($this->bulk('delete', range($article, $article + 100)));
        self::assertTrue(LibraryText::query()->whereKey($article)->exists());
    }

    public function testOnlyAModeratorOfTheLibraryActsOnTheArticles(): void
    {
        $article = $this->article('Kept', published: true);

        $response = $this->postForm(self::URL, ['bulk_action' => 'delete', 'ids' => [(string) $article], 'confirmed' => '1'], FunctionalUserFactory::create());

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertTrue(LibraryText::query()->whereKey($article)->exists());
    }

    /**
     * @param list<int>             $ids
     * @param array<string, string> $fields
     */
    private function bulk(string $action, array $ids, array $fields = []): Response
    {
        return $this->postForm(self::URL, $fields + ['bulk_action' => $action, 'ids' => array_map('strval', $ids), 'confirmed' => '1'], $this->supervisor);
    }

    private function assertRefused(Response $response): void
    {
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($this->document($response)->querySelector('.modal-body .alert-danger'), 'A dialog says why.');
    }

    private function article(string $name, bool $published): int
    {
        return Fixture::insert('library_texts', [
            'cat_id' => $this->section,
            'name'   => $name,
            'slug'   => strtolower($name),
            'text'   => 'Body',
            'premod' => $published ? 1 : 0,
            'time'   => 1700000000,
        ]);
    }

    private function value(int $article, string $column): int
    {
        return (int) LibraryText::query()->whereKey($article)->value($column);
    }

    private function document(Response $response): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
