<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An article waiting for a moderator is published from the list of the panel by a form, one or all
 * at once, and a published one is taken back; opening an address publishes nothing.
 */
final class LibraryModerationTest extends FunctionalTestCase
{
    private const string QUEUE = '/admin/library?status=awaiting';

    public function testAnArticleIsPublishedByAForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $article = $this->article('Draft', published: false);

        $queue = (string) $this->handleRequest(self::QUEUE, cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('action="/admin/library/articles/' . $article . '/publish"', $queue);

        $published = $this->postForm('/admin/library/articles/' . $article . '/publish', ['back' => self::QUEUE . '&q=dra'], $moderator);

        self::assertSame(self::QUEUE . '&q=dra', $published->headers->get('Location'), 'The list is opened as it was.');
        self::assertTrue($this->isPublished($article));
        self::assertStringContainsString(
            'data-admin-toast="success"',
            (string) $this->handleRequest(self::QUEUE, cookies: $this->actingAs($moderator))->getContent()
        );
    }

    public function testAnActionNeverLeadsOffTheList(): void
    {
        $article = $this->article('Draft', published: false);

        $published = $this->postForm(
            '/admin/library/articles/' . $article . '/publish',
            ['back' => 'https://example.com/admin/library'],
            FunctionalUserFactory::createSupervisor()
        );

        self::assertSame(self::QUEUE, $published->headers->get('Location'));
    }

    public function testAPublishedArticleIsHiddenAndDoesNotGoBackToTheQueue(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $article = $this->article('Read', published: true);

        $this->postForm('/admin/library/articles/' . $article . '/unpublish', [], $moderator);

        self::assertFalse($this->isPublished($article));
        self::assertSame(0, di(LibraryTextRepositoryInterface::class)->countAwaitingModeration(), 'The counters and the notifications ask for this.');
        $list = fn (string $status): string => (string) $this->handleRequest('/admin/library?status=' . $status, cookies: $this->actingAs($moderator))->getContent();
        $link = '/admin/library/articles/' . $article . '/edit';
        self::assertStringNotContainsString($link, $list('awaiting'));
        self::assertStringNotContainsString($link, $list('published'));
        self::assertStringContainsString($link, $list('hidden'));
        self::assertStringContainsString('badge-dot bg-secondary-subtle', $list(''), 'The whole list tells it from the others.');

        $this->postForm('/admin/library/articles/' . $article . '/publish', [], $moderator);

        self::assertTrue($this->isPublished($article));
    }

    public function testAllTheArticlesArePublishedAfterADialog(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $first = $this->article('First', published: false);
        $second = $this->article('Second', published: false);
        $hidden = $this->article('Hidden', published: true, active: false);

        $this->handleRequest('/admin/library/articles/publish-all', cookies: $this->actingAs($moderator));
        self::assertFalse($this->isPublished($first), 'The dialog publishes nothing.');

        $this->postForm('/admin/library/articles/publish-all', [], $moderator);

        self::assertTrue($this->isPublished($first));
        self::assertTrue($this->isPublished($second));
        self::assertFalse($this->isPublished($hidden), 'What a moderator has hidden is not in the queue.');
    }

    public function testOnlyAModeratorPublishes(): void
    {
        $article = $this->article('Draft', published: false);

        self::assertSame(403, $this->postForm('/admin/library/articles/' . $article . '/publish', [], FunctionalUserFactory::create())->getStatusCode());
        self::assertFalse($this->isPublished($article));
    }

    private function isPublished(int $article): bool
    {
        return Capsule::table('library_texts')->where('id', $article)->where('premod', 1)->where('active', 1)->exists();
    }

    private function article(string $name, bool $published, bool $active = true): int
    {
        return Fixture::insert('library_texts', [
            'cat_id' => Fixture::insert('library_cats', ['name' => 'A shelf']),
            'name'   => $name,
            'text'   => 'Body',
            'premod' => $published ? 1 : 0,
            'active' => $active ? 1 : 0,
        ]);
    }
}
