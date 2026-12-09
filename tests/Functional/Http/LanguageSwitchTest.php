<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;

/**
 * The language links of the top bar: what the visitor picks there is the language of the pages
 * that follow. The address with the language in it only sends the visitor back without it, so
 * that a search engine finds one address per page rather than one per language.
 */
final class LanguageSwitchTest extends FunctionalTestCase
{
    private const array LANGUAGES = [
        'en' => ['name' => 'English', 'version' => 1.0],
        'ru' => ['name' => 'Русский', 'version' => 1.0],
    ];

    public function testTheLanguagePickedByALinkIsRemembered(): void
    {
        $this->withConfig(['johncms' => ['lng' => 'en', 'lng_list' => self::LANGUAGES]], function (): void {
            $this->handleRequest('/?setlng=ru');

            self::assertStringContainsString('<html lang="ru"', (string) $this->handleRequest('/')->getContent());
        });
    }

    public function testALanguageTheSiteDoesNotHaveKeepsThePreviousChoice(): void
    {
        $this->withConfig(['johncms' => ['lng' => 'en', 'lng_list' => self::LANGUAGES]], function (): void {
            $this->handleRequest('/?setlng=ru');
            $this->handleRequest('/?setlng=klingon');

            self::assertStringContainsString('<html lang="ru"', (string) $this->handleRequest('/')->getContent());
        });
    }

    public function testTheLinkSendsBackToThePageWithoutTheLanguage(): void
    {
        $this->withConfig(['johncms' => ['lng' => 'en', 'lng_list' => self::LANGUAGES]], function (): void {
            $response = $this->handleRequest('/news/?page=2&setlng=ru&sort=new');

            self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
            self::assertSame('/news/?page=2&sort=new', $response->headers->get('Location'), 'The rest of the query stays.');
        });
    }

    public function testALanguageTheSiteDoesNotHaveIsTakenOutOfTheAddressToo(): void
    {
        $this->withConfig(['johncms' => ['lng' => 'en', 'lng_list' => self::LANGUAGES]], function (): void {
            self::assertSame('/', $this->handleRequest('/?setlng=klingon')->headers->get('Location'));
        });
    }

    public function testAFormSentToAnAddressWithTheLanguageIsNotSentBack(): void
    {
        $this->withConfig(['johncms' => ['lng' => 'en', 'lng_list' => self::LANGUAGES]], function (): void {
            self::assertNotSame(Response::HTTP_FOUND, $this->handleRequest('/forum/?setlng=ru', 'POST')->getStatusCode());
        });
    }
}
