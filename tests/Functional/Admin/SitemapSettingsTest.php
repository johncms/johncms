<?php

declare(strict_types=1);

namespace Tests\Functional\Admin;

use Johncms\Auth\Authorization\CorePermissions;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/** The page where the administrator corrects the sitemap, and the page left out of the index. */
final class SitemapSettingsTest extends FunctionalTestCase
{
    private const string URL = '/admin/settings/sitemap';

    public function testTheFormShowsTheSavedAddresses(): void
    {
        $content = $this->withConfig(
            ['johncms' => ['sitemap' => ['excluded' => ['/forum/*', '/help/'], 'additional' => ['/about.html']]]],
            fn (): string => (string) $this->handleRequest(self::URL, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getContent(),
        );

        self::assertStringContainsString(">/forum/*\n/help/</textarea>", $content);
        self::assertStringContainsString('>/about.html</textarea>', $content);
    }

    public function testThePageIsForThoseWhoManageTheSettings(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS], level: 60);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest(self::URL, cookies: $this->actingAs($moderator))->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->postForm(self::URL, ['excluded' => '/'], $moderator)->getStatusCode());
    }

    #[DataProvider('wrongAddresses')]
    public function testAWrongAddressComesBackWithTheForm(string $field, string $address): void
    {
        $before = config('johncms.sitemap');

        $response = $this->postForm(self::URL, [$field => "/right/\n" . $address], FunctionalUserFactory::createSupervisor());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $content = html_entity_decode((string) $response->getContent(), ENT_QUOTES);
        self::assertSame(1, substr_count($content, ' is-invalid"'));
        self::assertMatchesRegularExpression('/ is-invalid"[^>]* name="' . $field . '"/', $content);
        self::assertStringContainsString(">/right/\n" . $address . '</textarea>', $content);
        self::assertSame($before, config('johncms.sitemap'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongAddresses(): iterable
    {
        yield 'no slash' => ['additional', 'about.html'];
        yield 'no scheme' => ['excluded', '//example.com/a'];
        yield 'another scheme' => ['additional', 'javascript:alert(1)'];
        yield 'a mask among the added' => ['additional', '/pages/*'];
    }

    public function testTheOnlineListIsKeptOutOfTheIndex(): void
    {
        foreach (['/online/', '/online/history/'] as $url) {
            self::assertStringContainsString(
                '<meta name="robots" content="noindex,follow">',
                (string) $this->handleRequest($url)->getContent()
            );
        }
    }
}
