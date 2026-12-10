<?php

declare(strict_types=1);

namespace Tests\Functional\Community;

use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class CatalogTest extends FunctionalTestCase
{
    public function testDirectoryShowsTheSameEligibleAccountsAsItsSubsections(): void
    {
        $birthday = ['dayb' => (int) date('j'), 'monthb' => (int) date('n')];
        FunctionalUserFactory::createWithPermissions([], $birthday + ['name' => 'FirstBirthdayMember']);
        FunctionalUserFactory::createWithPermissions([], $birthday + ['name' => 'SecondBirthdayMember']);
        FunctionalUserFactory::createWithPermissions([], $birthday + ['name' => 'UnverifiedBirthdayMember', 'email_confirmed' => 0]);

        $this->withConfig(['johncms' => ['user_email_confirmation' => 1]], function (): void {
            $response = $this->handleRequest('/community/');
            self::assertSame(200, $response->getStatusCode());
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
            foreach (['administration', 'birthdays'] as $section) {
                $badge = $page->querySelector('a[href="/community/' . $section . '/"] .counter-badge');
                self::assertNotNull($badge);
                self::assertSame('2', trim($badge->textContent));
            }

            foreach (['users', 'birthdays'] as $section) {
                $page = (string) $this->handleRequest('/community/' . $section . '/')->getContent();
                $first = strpos($page, 'FirstBirthdayMember');
                $second = strpos($page, 'SecondBirthdayMember');
                self::assertNotFalse($first);
                self::assertNotFalse($second);
                self::assertLessThan($second, $first);
                self::assertStringNotContainsString('UnverifiedBirthdayMember', $page);
            }
        });
    }

    public function testSearchDistinguishesInitialInvalidAndEmptyQueries(): void
    {
        $initial = $this->search('');
        self::assertNull($initial->querySelector('.site-empty-state, .is-invalid'));
        self::assertSame('noindex,follow', $initial->querySelector('meta[name="robots"]')?->getAttribute('content'));

        $invalid = $this->search('?search=a');
        self::assertSame('a', $invalid->querySelector('input[aria-invalid="true"]')?->getAttribute('value'));
        self::assertNull($invalid->querySelector('.site-empty-state'));

        $empty = $this->search('?search=insignificant');
        self::assertSame('insignificant', $empty->querySelector('#community-search')?->getAttribute('value'));
        self::assertNotNull($empty->querySelector('.site-empty-state'));
    }

    public function testDirectoryQueriesDoNotGrowWithTheNumberOfRows(): void
    {
        $viewer = FunctionalUserFactory::createSupervisor();
        $cookies = $this->actingAs($viewer);
        $this->handleRequest('/community/users/', cookies: $cookies);
        $connection = Capsule::connection();
        $connection->enableQueryLog();
        try {
            $connection->flushQueryLog();
            self::assertSame(200, $this->handleRequest('/community/users/', cookies: $cookies)->getStatusCode());
            $initial = count($connection->getQueryLog());

            for ($i = 0; $i < 6; ++$i) {
                FunctionalUserFactory::createWithPermissions([]);
            }

            $connection->flushQueryLog();
            $expanded = $this->handleRequest('/community/users/', cookies: $cookies, catch: false);
            self::assertSame(200, $expanded->getStatusCode());
            self::assertSame($initial, count($connection->getQueryLog()));
        } finally {
            $connection->disableQueryLog();
            $connection->flushQueryLog();
        }
    }

    private function search(string $query): HTMLDocument
    {
        $response = $this->handleRequest('/community/search/' . $query);
        self::assertSame(200, $response->getStatusCode());

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
