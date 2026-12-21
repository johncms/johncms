<?php

declare(strict_types=1);

namespace Tests\Functional\Library;

use Dom\HTMLDocument;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/** The screens of the library in the panel: it opens on the articles, and each screen has its tab. */
final class LibraryAdminNavigationTest extends FunctionalTestCase
{
    private const array TABS = ['/admin/library', '/admin/library/sections', '/admin/library/settings'];

    public function testTheLibraryOpensOnTheArticlesAndEachScreenMarksItsOwnTab(): void
    {
        $supervisor = FunctionalUserFactory::createSupervisor();

        foreach (self::TABS as $url) {
            $page = $this->page($url, $supervisor);
            $tabs = [];
            foreach ($page->querySelectorAll('.nav-tabs .nav-link') as $tab) {
                $tabs[] = $tab->getAttribute('href');
            }

            self::assertSame(self::TABS, $tabs, $url);
            self::assertSame($url, $page->querySelector('.nav-tabs .nav-link.active')?->getAttribute('href'), $url);
        }

        self::assertNotNull($this->page('/admin/library', $supervisor)->querySelector('[data-live-list-region="results"]'), 'The list of the articles.');
    }

    public function testASectionLeadsToItsArticles(): void
    {
        $section = Fixture::insert('library_cats', ['name' => 'Prose', 'slug' => 'prose']);

        $tree = $this->page('/admin/library/sections', FunctionalUserFactory::createSupervisor());

        self::assertSame('/admin/library?section=' . $section, $tree->querySelector('.admin-tree .admin-list-name')?->getAttribute('href'));
    }

    public function testTheFormerAddressOfTheListIsGone(): void
    {
        $response = $this->handleRequest('/admin/library/articles', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    private function page(string $url, User $user): HTMLDocument
    {
        return HTMLDocument::createFromString((string) $this->handleRequest($url, cookies: $this->actingAs($user))->getContent(), LIBXML_NOERROR);
    }
}
