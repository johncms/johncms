<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A member rates an article by a form of its own and is sent back to the article; reading an
 * article, or sending anything else to it, votes for nothing.
 */
final class LibraryVoteTest extends FunctionalTestCase
{
    private int $article;

    protected function setUp(): void
    {
        parent::setUp();

        $this->article = Fixture::insert('library_texts', [
            'cat_id' => Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'shelf']),
            'name'   => 'An article',
            'slug'   => 'an-article',
            'text'   => 'Body',
            'premod' => 1,
        ]);
    }

    public function testAMemberVotesAndChangesTheScore(): void
    {
        $member = FunctionalUserFactory::create();

        $voted = $this->postForm('/library/article/' . $this->article . '/vote', ['vote' => '4'], $member);
        $this->postForm('/library/article/' . $this->article . '/vote', ['vote' => '2'], $member);

        self::assertSame('/library/shelf/an-article-' . $this->article . '/', $voted->headers->get('Location'));
        self::assertSame([2], array_map('intval', Capsule::table('cms_library_rating')->where('st_id', $this->article)->pluck('point')->all()));
    }

    public function testAScoreOutsideTheStarsIsRefused(): void
    {
        $this->postForm('/library/article/' . $this->article . '/vote', ['vote' => '9'], FunctionalUserFactory::create());

        self::assertFalse(Capsule::table('cms_library_rating')->exists());
    }

    public function testTheOldFormOfTheArticleVotesForNothing(): void
    {
        $member = FunctionalUserFactory::create();

        $this->postForm('/library/shelf/an-article-' . $this->article . '/', ['vote' => '5', 'rating_submit' => '1'], $member);

        self::assertFalse(Capsule::table('cms_library_rating')->exists());
    }

    public function testAGuestDoesNotVote(): void
    {
        $response = $this->handleRequest('/library/article/' . $this->article . '/vote', 'POST', $this->withCsrfToken(['vote' => '5']));

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse(Capsule::table('cms_library_rating')->exists());
    }

    public function testTheArticleShowsTheStarsOfTheVoteWithTheScoreGiven(): void
    {
        $member = FunctionalUserFactory::create();
        $this->postForm('/library/article/' . $this->article . '/vote', ['vote' => '3'], $member);

        $page = (string) $this->handleRequest('/library/shelf/an-article-' . $this->article . '/', cookies: $this->actingAs($member))->getContent();
        $guest = (string) $this->handleRequest('/library/shelf/an-article-' . $this->article . '/')->getContent();

        self::assertSame(5, substr_count($page, 'name="vote"'));
        self::assertSame(3, substr_count($page, 'site-lib-vote__star--on'));
        self::assertStringContainsString('data-toast="success"', $page);
        self::assertStringNotContainsString('name="vote"', $guest);
    }
}
