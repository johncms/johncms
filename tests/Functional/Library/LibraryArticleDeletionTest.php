<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * An article and its cover are deleted from a dialog of the panel; opening the dialog deletes
 * nothing.
 */
final class LibraryArticleDeletionTest extends FunctionalTestCase
{
    public function testAnArticleIsDeletedAfterADialog(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $section = Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'a-shelf']);
        $article = Fixture::insert('library_texts', ['cat_id' => $section, 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);
        Fixture::insert('library_tags', ['lib_text_id' => $article, 'tag_name' => 'tag']);
        Fixture::insert('cms_library_rating', ['st_id' => $article, 'user_id' => $moderator->id, 'point' => 5]);

        $url = '/admin/library/articles/' . $article . '/delete';
        $list = '/admin/library/articles?section=' . $section;

        $dialog = (string) $this->handleRequest($url . '?' . http_build_query(['back' => $list]), cookies: $this->actingAs($moderator))->getContent();
        self::assertStringContainsString('name="back" value="' . $list . '"', $dialog);
        self::assertTrue(Capsule::table('library_texts')->where('id', $article)->exists(), 'The dialog deletes nothing.');

        $deleted = $this->postForm($url, ['back' => $list], $moderator);

        self::assertSame(302, $deleted->getStatusCode());
        self::assertSame($list, $deleted->headers->get('Location'));
        self::assertFalse(Capsule::table('library_texts')->where('id', $article)->exists());
        self::assertFalse(Capsule::table('library_tags')->where('lib_text_id', $article)->exists());
        self::assertFalse(Capsule::table('cms_library_rating')->where('st_id', $article)->exists());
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

        self::assertSame(403, $this->postForm('/admin/library/articles/' . $article . '/delete', [], $author)->getStatusCode());
        self::assertTrue(Capsule::table('library_texts')->where('id', $article)->exists());
    }

    public function testTheCoverIsDeletedFromTheFormOfTheArticleAndLeadsBackToIt(): void
    {
        $moderator = FunctionalUserFactory::createSupervisor();
        $article = Fixture::insert('library_texts', ['cat_id' => Fixture::insert('library_cats', ['name' => 'A shelf']), 'name' => 'An article', 'text' => 'Body', 'premod' => 1]);
        $url = '/admin/library/articles/' . $article . '/cover/delete';
        $form = '/admin/library/articles/' . $article . '/edit?back=%2Fadmin%2Flibrary%2Farticles%3Fq%3Dan';

        self::assertSame(200, $this->handleRequest($url, cookies: $this->actingAs($moderator))->getStatusCode());

        $deleted = $this->postForm($url, ['back' => $form], $moderator);

        self::assertSame($form, $deleted->headers->get('Location'));
        self::assertStringContainsString('data-admin-toast="success"', (string) $this->handleRequest($form, cookies: $this->actingAs($moderator))->getContent());

        $fromList = $this->postForm($url, ['back' => 'https://example.com/'], $moderator);
        self::assertSame('/admin/library/articles', $fromList->headers->get('Location'));
    }
}
