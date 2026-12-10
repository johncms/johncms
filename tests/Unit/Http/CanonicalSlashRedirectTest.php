<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Johncms\Http\CanonicalSlashRedirect;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page opened without its trailing slash moves to the address its canonical names, and nothing
 * else moves.
 */
final class CanonicalSlashRedirectTest extends TestCase
{
    public function testAPageWithoutTheSlashOfItsCanonicalMovesThere(): void
    {
        $response = $this->redirect('/news?page=2', 'https://example.com/news/?page=2');

        self::assertNotNull($response);
        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
        self::assertSame('/news/?page=2', $response->headers->get('Location'));
    }

    public function testAnEncodedPathIsComparedDecoded(): void
    {
        $response = $this->redirect('/forum/%D1%82%D0%B5%D0%BC%D0%B0', 'https://example.com/forum/тема/');

        self::assertSame('/forum/%D1%82%D0%B5%D0%BC%D0%B0/', $response?->headers->get('Location'));
    }

    public function testAPageAlreadyAtItsAddressStays(): void
    {
        self::assertNull($this->redirect('/news/', 'https://example.com/news/'));
    }

    public function testACanonicalWithoutTheSlashIsTheAddressItself(): void
    {
        self::assertNull($this->redirect('/legal/terms.html', 'https://example.com/legal/terms.html'));
    }

    public function testACanonicalOfAnotherPageIsNoReasonToMove(): void
    {
        self::assertNull($this->redirect('/news/search', 'https://example.com/news/'));
    }

    public function testAPageWithoutACanonicalStays(): void
    {
        self::assertNull($this->redirect('/news', ''));
    }

    public function testAFormSentWithoutTheSlashIsNotRedirected(): void
    {
        self::assertNull($this->redirect('/news', 'https://example.com/news/', method: 'POST'));
    }

    public function testAnErrorPageStays(): void
    {
        self::assertNull($this->redirect('/news', 'https://example.com/news/', status: Response::HTTP_NOT_FOUND));
    }

    public function testAResultThatIsNotAPageStays(): void
    {
        $redirect = new CanonicalSlashRedirect();

        self::assertNull($redirect->redirectFor(Request::create('/news'), new Response('text')));
    }

    private function redirect(
        string $uri,
        string $canonical,
        string $method = 'GET',
        int $status = Response::HTTP_OK,
    ): ?Response {
        $view = new ViewResponse(template: 'page.twig', data: ['canonical' => $canonical], status: $status);

        return (new CanonicalSlashRedirect())->redirectFor(Request::create(uri: $uri, method: $method), $view);
    }
}
