<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Dom\HTMLDocument;
use Johncms\Modules\Homepage\Controllers\HomepageController;
use Johncms\Router\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouteCollection;
use Tests\Functional\FunctionalTestCase;

/**
 * A page whose address names its language (Route::LOCALE_PARAMETER): it is served in that
 * language whatever the visitor chose before, and the choice stays for the pages that follow.
 * The home page is the one a module serves so, hence the route of these tests.
 */
final class RouteLocaleTest extends FunctionalTestCase
{
    private const string ROUTE = 'test.localized_homepage';

    private const array LANGUAGES = [
        'en' => ['name' => 'English', 'version' => 1.0],
        'ru' => ['name' => 'Русский', 'version' => 1.0],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $route = (new Route('GET', '/{' . Route::LOCALE_PARAMETER . '}', HomepageController::class))
            ->requirements([Route::LOCALE_PARAMETER => 'en|ru|xx']);
        $this->routes()->add(self::ROUTE, $route->compile());
    }

    protected function tearDown(): void
    {
        $this->routes()->remove(self::ROUTE);

        parent::tearDown();
    }

    public function testThePageIsServedInTheLanguageOfItsAddress(): void
    {
        $response = $this->withLanguages(fn (): Response => $this->handleRequest(
            uri:    '/ru/',
            server: ['HTTP_ACCEPT_LANGUAGE' => 'en'],
        ));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<html lang="ru"', (string) $response->getContent());
        self::assertFalse($response->hasVary(), 'The language of the address is no business of a cache.');
    }

    public function testTheLanguageOfTheAddressWinsOverAnEarlierChoice(): void
    {
        $this->withLanguages(function (): void {
            $this->handleRequest('/?setlng=en');

            self::assertStringContainsString('<html lang="ru"', (string) $this->handleRequest('/ru/')->getContent());
        });
    }

    public function testTheLanguageOfTheAddressIsRemembered(): void
    {
        $this->withLanguages(function (): void {
            $this->handleRequest('/ru/');

            self::assertStringContainsString('<html lang="ru"', (string) $this->handleRequest(
                uri:    '/',
                server: ['HTTP_ACCEPT_LANGUAGE' => 'en'],
            )->getContent());
        });
    }

    public function testALanguageTheSiteDoesNotOfferIsNotFound(): void
    {
        // xx passes the requirements of the route, but the site has no such language.
        $response = $this->withLanguages(fn (): Response => $this->handleRequest('/xx/'));

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testTheHomePageNamesTheAddressItIsServedAt(): void
    {
        $page = HTMLDocument::createFromString(
            (string) $this->withLanguages(fn (): Response => $this->handleRequest('/ru/'))->getContent(),
            LIBXML_NOERROR,
        );

        self::assertStringEndsWith('/ru/', (string) $page->querySelector('link[rel="canonical"]')?->getAttribute('href'));
    }

    public function testTheAddressWithoutTheSlashMovesToTheOneWithIt(): void
    {
        $response = $this->withLanguages(fn (): Response => $this->handleRequest('/ru'));

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
        self::assertSame('/ru/', $response->headers->get('Location'));
    }

    private function withLanguages(callable $test): mixed
    {
        return $this->withConfig(['johncms' => ['lng' => 'en', 'lng_list' => self::LANGUAGES]], $test);
    }

    private function routes(): RouteCollection
    {
        /** @var RouteCollection $routes */
        $routes = $this->container()->get(RouteCollection::class);

        return $routes;
    }
}
