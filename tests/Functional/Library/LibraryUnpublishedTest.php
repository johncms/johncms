<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;

/**
 * An article waiting for a moderator stays out of every listing a reader opens.
 */
final class LibraryUnpublishedTest extends FunctionalTestCase
{
    public function testTheListingsLeaveOutAnArticleWaitingForModeration(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'A shelf', 'slug' => 'shelf']);
        $hidden = Fixture::insert('library_texts', [
            'cat_id' => $section, 'name' => 'Hidden draft', 'text' => 'Body', 'premod' => 0,
            'count_views' => 50, 'comm_count' => 5, 'time' => time(),
        ]);
        Fixture::insert('library_tags', ['lib_text_id' => $hidden, 'tag_name' => 'secret']);
        Fixture::insert('cms_library_rating', ['st_id' => $hidden, 'user_id' => 1, 'point' => 5]);

        foreach (['/library/top/', '/library/top/?sort=rating', '/library/top/?sort=comm', '/library/new/', '/library/tags/?tag=secret'] as $url) {
            self::assertStringNotContainsString('Hidden draft', (string) $this->handleRequest($url)->getContent(), $url);
        }
    }
}
