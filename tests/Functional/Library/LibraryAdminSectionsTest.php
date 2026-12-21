<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The panel shows every section of the library under its parent, with all its articles counted.
 */
final class LibraryAdminSectionsTest extends FunctionalTestCase
{
    public function testTheTreeShowsEverySectionWithItsArticles(): void
    {
        $folder = Fixture::insert('library_cats', ['name' => 'Programming', 'slug' => 'programming', 'dir' => 1]);
        $php = Fixture::insert('library_cats', ['name' => 'PHP', 'slug' => 'php', 'parent' => $folder, 'user_add' => 1]);
        foreach ([1, 0] as $published) {
            Fixture::insert('library_texts', ['cat_id' => $php, 'name' => 'An article', 'text' => 'Body', 'premod' => $published]);
        }

        $page = (string) $this->handleRequest('/admin/library', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent();

        self::assertStringContainsString('--depth: 1', $page, 'A subsection is indented under its parent.');
        self::assertSame(2, preg_match_all('#admin-library-tree__count">\s*(<a[^>]*>)?2\s*<#', $page), 'The articles waiting for a moderator count too.');
        self::assertSame(1, substr_count($page, 'admin-library-tree__open'));
        self::assertStringContainsString('href="/admin/library/sections/new?parent=' . $folder . '"', $page);
        self::assertStringContainsString('href="/admin/library/articles/new?section=' . $php . '"', $page);
        self::assertStringNotContainsString('name="direction"', $page, 'A single section of a level has nowhere to move.');
    }
}
