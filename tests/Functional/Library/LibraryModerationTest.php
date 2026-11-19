<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An article waiting for a moderator is published by a form; opening an address publishes nothing.
 */
final class LibraryModerationTest extends FunctionalTestCase
{
    public function testAnArticleIsPublishedByAForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $article = $this->waiting();

        $this->handleRequest('/library/premod?approve=' . $article, cookies: $this->actingAs($moderator));
        self::assertSame(0, (int) Capsule::table('library_texts')->where('id', $article)->value('premod'), 'Opening the address publishes nothing.');

        $approved = $this->postForm('/library/premod/' . $article . '/approve', [], $moderator);

        self::assertSame('/library/premod', $approved->headers->get('Location'));
        self::assertSame(1, (int) Capsule::table('library_texts')->where('id', $article)->value('premod'));
        self::assertStringContainsString('data-toast="success"', (string) $this->handleRequest('/library/premod', cookies: $this->actingAs($moderator))->getContent());
    }

    public function testAllTheArticlesArePublishedOnlyByAConfirmedForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $first = $this->waiting();
        $second = $this->waiting();

        $this->handleRequest('/library/premod?approve-all', cookies: $this->actingAs($moderator));
        self::assertSame(409, $this->postForm('/library/premod/approve-all', [], $moderator)->getStatusCode());
        self::assertSame(0, Capsule::table('library_texts')->whereIn('id', [$first, $second])->where('premod', 1)->count());

        $this->postForm('/library/premod/approve-all', ['confirmed' => '1'], $moderator);

        self::assertSame(2, Capsule::table('library_texts')->whereIn('id', [$first, $second])->where('premod', 1)->count());
    }

    public function testOnlyAModeratorPublishes(): void
    {
        $article = $this->waiting();

        self::assertSame(403, $this->postForm('/library/premod/' . $article . '/approve', [], FunctionalUserFactory::create())->getStatusCode());
        self::assertSame(0, (int) Capsule::table('library_texts')->where('id', $article)->value('premod'));
    }

    private function waiting(): int
    {
        return Fixture::insert('library_texts', [
            'cat_id' => Fixture::insert('library_cats', ['name' => 'A shelf']),
            'name'   => 'An article',
            'text'   => 'Body',
            'premod' => 0,
        ]);
    }
}
