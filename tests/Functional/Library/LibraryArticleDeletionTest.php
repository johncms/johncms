<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An article is deleted by a form that asks first; opening an address or a form sent without the
 * answer of the dialog deletes nothing.
 */
final class LibraryArticleDeletionTest extends FunctionalTestCase
{
    public function testAnArticleIsDeletedOnlyByAConfirmedForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'a-shelf']);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);
        Fixture::insert('library_tags', ['lib_text_id' => $article, 'tag_name' => 'tag']);
        Fixture::insert('cms_library_rating', ['st_id' => $article, 'user_id' => $moderator->id, 'point' => 5]);

        $this->handleRequest('/library/article/' . $article . '/delete?yes', cookies: $this->actingAs($moderator));
        self::assertTrue(Capsule::table('library_texts')->where('id', $article)->exists(), 'Opening the address deletes nothing.');

        self::assertSame(409, $this->postForm('/library/article/' . $article . '/delete', [], $moderator)->getStatusCode());
        self::assertTrue(Capsule::table('library_texts')->where('id', $article)->exists());

        $deleted = $this->postForm('/library/article/' . $article . '/delete', ['confirmed' => '1'], $moderator);

        self::assertSame(302, $deleted->getStatusCode());
        self::assertSame('/library/a-shelf/', $deleted->headers->get('Location'));
        self::assertFalse(Capsule::table('library_texts')->where('id', $article)->exists());
        self::assertFalse(Capsule::table('library_tags')->where('lib_text_id', $article)->exists());
        self::assertFalse(Capsule::table('cms_library_rating')->where('st_id', $article)->exists());

        $page = (string) $this->handleRequest('/library/a-shelf/', cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('data-toast="success"', $page);
    }

    public function testOnlyAModeratorDeletesAnArticle(): void
    {
        $author = FunctionalUserFactory::create();
        $article = Fixture::insert('library_texts', [
            'cat_id'      => Fixture::insert('library_cats', ['name' => 'A shelf']),
            'name'        => 'An article',
            'text'        => 'Body',
            'premod'      => 1,
            'uploader_id' => $author->id,
        ]);

        self::assertSame(403, $this->postForm('/library/article/' . $article . '/delete', ['confirmed' => '1'], $author)->getStatusCode());
        self::assertTrue(Capsule::table('library_texts')->where('id', $article)->exists());
    }

    public function testTheCoverIsDeletedOnlyByAConfirmedForm(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $article = Fixture::insert('library_texts', ['cat_id' => Fixture::insert('library_cats', ['name' => 'A shelf']), 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);
        $url = '/library/article/' . $article . '/image/delete';

        self::assertSame(404, $this->handleRequest($url . '?yes', cookies: $this->actingAs($moderator))->getStatusCode());
        self::assertSame(409, $this->postForm($url, [], $moderator)->getStatusCode());

        $deleted = $this->postForm($url, ['confirmed' => '1'], $moderator);

        self::assertSame(302, $deleted->getStatusCode());
        self::assertSame('/library/article/' . $article . '/edit', $deleted->headers->get('Location'));
        $form = (string) $this->handleRequest('/library/article/' . $article . '/edit', cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('data-toast="success"', $form);
    }
}
