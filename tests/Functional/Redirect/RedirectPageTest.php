<?php

declare(strict_types=1);

namespace Tests\Functional\Redirect;

use Tests\Functional\FunctionalTestCase;

/**
 * The warning before an external link speaks the language of the site: its strings live in the
 * dictionary of the module, not in the one of the core.
 */
final class RedirectPageTest extends FunctionalTestCase
{
    public function testTheWarningIsTranslatedFromTheDictionaryOfTheModule(): void
    {
        $page = $this->withConfig(['johncms' => ['lng' => 'ru']], function (): string {
            return (string) $this->handleRequest('/redirect?url=' . rawurlencode('https://example.com/'))->getContent();
        });

        self::assertStringContainsString('Перенаправление на внешнюю ссылку', $page);
        self::assertStringContainsString('Перейти по ссылке', $page);
        self::assertStringContainsString('Назад', $page);
    }
}
