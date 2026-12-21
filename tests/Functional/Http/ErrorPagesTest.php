<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Dom\HTMLDocument;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The pages of the errors say what happened under its number and lead away from there.
 */
final class ErrorPagesTest extends FunctionalTestCase
{
    public function testAMissingPageLeadsHome(): void
    {
        $page = $this->page($this->handleRequest('/no-such-page'), Response::HTTP_NOT_FOUND);

        self::assertSame('404', $this->code($page, 'site'));
        self::assertSame(['/'], $this->actions($page, 'site'));
        self::assertStringContainsString('404', $page->title, 'The document keeps the number the heading leaves out.');
    }

    public function testAMissingRecordOfThePanelLeadsToThePanel(): void
    {
        $response = $this->handleRequest('/admin/downloads/files/999999', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));
        $page = $this->page($response, Response::HTTP_NOT_FOUND);

        self::assertSame('404', $this->code($page, 'admin'));
        self::assertSame(['/admin'], $this->actions($page, 'admin'));
    }

    public function testARefusalOffersAGuestToSignIn(): void
    {
        $page = $this->page($this->handleRequest('/profile/1'), Response::HTTP_FORBIDDEN);

        self::assertSame('403', $this->code($page, 'site'));
        self::assertNotNull($page->querySelector('.site-error-page--danger'));
        self::assertSame(['/login/', '/'], $this->actions($page, 'site'));
    }

    public function testAMemberRefusedThePanelIsLedToTheSite(): void
    {
        $response = $this->handleRequest('/admin/downloads', cookies: $this->actingAs(FunctionalUserFactory::create()));
        $page = $this->page($response, Response::HTTP_FORBIDDEN);

        self::assertSame('403', $this->code($page, 'admin'));
        self::assertSame(['/'], $this->actions($page, 'admin'));
    }

    public function testAnUnconfirmedActionIsAWarning(): void
    {
        $page = $this->page($this->postForm('/forum/search/history/clear/', [], FunctionalUserFactory::create()), Response::HTTP_CONFLICT);

        self::assertSame('409', $this->code($page, 'site'));
        self::assertNotNull($page->querySelector('.site-error-page--warning'));
        self::assertSame(['/'], $this->actions($page, 'site'));
    }

    private function page(Response $response, int $status): HTMLDocument
    {
        self::assertSame($status, $response->getStatusCode());

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    /** The number as it is drawn: its zero is the frame with the icon. */
    private function code(HTMLDocument $page, string $prefix): string
    {
        self::assertNotNull($page->querySelector('.' . $prefix . '-error-page__gap svg'));
        $digits = [];
        foreach ($page->querySelectorAll('.' . $prefix . '-error-page__code > span') as $digit) {
            $digits[] = trim((string) $digit->textContent) ?: '0';
        }

        return implode('', $digits);
    }

    /** @return list<string> */
    private function actions(HTMLDocument $page, string $prefix): array
    {
        $urls = [];
        foreach ($page->querySelectorAll('.' . $prefix . '-error-page__actions a') as $link) {
            $urls[] = (string) $link->getAttribute('href');
        }

        return $urls;
    }
}
