<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;

/**
 * A visitor who chose no language sees the site in the language of their browser when the site
 * offers it, and in the default one otherwise. Such a page says that it varies by Accept-Language,
 * so a shared cache keeps one copy per language.
 */
final class BrowserLanguageTest extends FunctionalTestCase
{
    private const array CONFIG = [
        'johncms' => [
            'lng'      => 'en',
            'lng_list' => [
                'en' => ['name' => 'English', 'version' => 1.0],
                'ru' => ['name' => 'Русский', 'version' => 1.0],
            ],
        ],
    ];

    public function testAGuestSeesTheLanguageOfTheBrowser(): void
    {
        $response = $this->withConfig(self::CONFIG, fn (): Response => $this->handleRequest(
            uri: '/',
            server: ['HTTP_ACCEPT_LANGUAGE' => 'ru-RU,ru;q=0.9,en;q=0.8'],
        ));

        self::assertStringContainsString('<html lang="ru"', (string) $response->getContent());
        self::assertContains('Accept-Language', $response->getVary());
    }

    public function testALanguageTheSiteDoesNotHaveGivesTheDefaultOne(): void
    {
        $response = $this->withConfig(self::CONFIG, fn (): Response => $this->handleRequest(
            uri: '/',
            server: ['HTTP_ACCEPT_LANGUAGE' => 'ja-JP,ja;q=0.9'],
        ));

        self::assertStringContainsString('<html lang="en"', (string) $response->getContent());
        self::assertContains('Accept-Language', $response->getVary(), 'Another browser could get another language.');
    }

    public function testAChosenLanguageNeitherFollowsTheBrowserNorVaries(): void
    {
        $response = $this->withConfig(self::CONFIG, function (): Response {
            $this->handleRequest('/?setlng=en');

            return $this->handleRequest(uri: '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'ru']);
        });

        self::assertStringContainsString('<html lang="en"', (string) $response->getContent());
        self::assertNotContains('Accept-Language', $response->getVary());
    }
}
