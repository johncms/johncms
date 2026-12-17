<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use Gettext\TranslatorFunctions;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\System\i18n\Translator;
use Johncms\Users\UserPlaceFormatter;
use Johncms\Users\VisitorPlaceProviderInterface;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAccessChecker;
use Twig\Markup;

final class UserPlaceFormatterTest extends TestCase
{
    private Translator $translator;

    protected function setUp(): void
    {
        // The dictionary of places is written with d__().
        $this->translator = new Translator();
        TranslatorFunctions::register($this->translator);
    }

    public function testAModuleNamesThePlacesOfItsOwnBeforeTheDictionaryIsAsked(): void
    {
        $formatter = new UserPlaceFormatter(new FakeAccessChecker(), $this->translator, [
            $this->provider('/forum', 'In the topic of the forum'),
        ]);

        self::assertSame('In the topic of the forum', (string) $formatter->format('/forum/editors/tabs-1/'));
    }

    public function testAPlaceNoModuleClaimsIsLookedUpInTheDictionary(): void
    {
        $formatter = new UserPlaceFormatter(new FakeAccessChecker(), $this->translator, [
            $this->provider('/forum', 'In the topic of the forum'),
        ]);

        self::assertStringContainsString('/news/"', (string) $formatter->format('/news'));
    }

    public function testClubPlacesAreDisplayedAsThePublicGuestbook(): void
    {
        foreach ([[], [CorePermissions::USERS_ORIGIN_VIEW]] as $permissions) {
            $formatter = new UserPlaceFormatter(new FakeAccessChecker($permissions), $this->translator, []);

            $guestbook = (string) $formatter->format('/guestbook/');
            self::assertStringContainsString('/guestbook/"', $guestbook);
            self::assertSame($guestbook, (string) $formatter->format('/admin-club/'));
            self::assertSame($guestbook, (string) $formatter->format('/admin-club/edit?id=10'));
        }
    }

    public function testTheDictionaryFollowsAChangeOfTheLocale(): void
    {
        $this->translator->addTranslationDomain(Translator::SYSTEM_DOMAIN, ROOT_PATH . 'system/locale');
        $formatter = new UserPlaceFormatter(new FakeAccessChecker(), $this->translator, []);

        $this->translator->setLocale('ru');
        $russian = (string) $formatter->format('/guestbook/');
        $this->translator->setLocale('en');
        $english = (string) $formatter->format('/guestbook/');

        self::assertStringContainsString('>Гостевая<', $russian);
        self::assertStringContainsString('>Guestbook<', $english);
    }

    private function provider(string $prefix, string $name): VisitorPlaceProviderInterface
    {
        return new readonly class ($prefix, $name) implements VisitorPlaceProviderInterface {
            public function __construct(private string $prefix, private string $name)
            {
            }

            public function describe(string $place): ?Markup
            {
                return str_starts_with($place, $this->prefix) ? new Markup($this->name, 'UTF-8') : null;
            }
        };
    }
}
