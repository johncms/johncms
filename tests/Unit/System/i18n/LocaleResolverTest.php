<?php

declare(strict_types=1);

namespace Tests\Unit\System\i18n;

use Johncms\Config\ConfigRepository;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\System\i18n\LocaleResolver;
use Johncms\Users\User;
use Tests\Support\CurrentUserFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class LocaleResolverTest extends TestCase
{
    private Session $session;

    protected function setUp(): void
    {
        ConfigRepository::init(
            [
                'johncms' => [
                    'lng'      => 'en',
                    'lng_list' => ['en' => 'English', 'ru' => 'Russian'],
                ],
            ]
        );

        $this->session = new Session(new MockArraySessionStorage());
    }

    public function testTheRequestedLocaleWinsAndIsRemembered(): void
    {
        $locale = $this->resolve('/?setlng=ru', $this->userWithLocale('en'));

        self::assertSame('ru', $locale);
        self::assertSame('ru', $this->session->get('lng'));
    }

    public function testAnUnknownRequestedLocaleIsIgnored(): void
    {
        self::assertSame('en', $this->resolve('/?setlng=klingon', new User()));
    }

    public function testTheLocaleOfTheSessionIsUsedWhenNothingIsRequested(): void
    {
        $this->session->set('lng', 'ru');

        self::assertSame('ru', $this->resolve('/', $this->userWithLocale('en')));
    }

    public function testTheLocaleOfTheProfileIsUsedWhenTheSessionHasNone(): void
    {
        $locale = $this->resolve('/', $this->userWithLocale('ru'));

        self::assertSame('ru', $locale);
        self::assertSame('ru', $this->session->get('lng'));
    }

    public function testTheLanguageOfTheBrowserIsUsedWhenTheSiteOffersIt(): void
    {
        $locale = $this->resolve('/', new User(), 'ru-RU,ru;q=0.9');

        self::assertSame('ru', $locale);
        self::assertFalse($this->session->has('lng'), 'The language of the browser is not remembered.');
    }

    public function testTheFirstOfferedLanguageOfTheBrowserWins(): void
    {
        self::assertSame('ru', $this->resolve('/', new User(), 'de;q=1, en;q=0.5, ru;q=0.8'));
    }

    /**
     * Chinese is two languages of the site, one per script: the region of the browser picks it.
     */
    public function testTheRegionOfAChineseBrowserPicksTheScript(): void
    {
        ConfigRepository::init(
            [
                'johncms' => [
                    'lng'      => 'en',
                    'lng_list' => ['en' => 'English', 'zh-Hans' => '简体中文', 'zh-Hant' => '繁體中文'],
                ],
            ]
        );

        self::assertSame('zh-Hant', $this->resolve('/', new User(), 'zh-TW,zh;q=0.9'));
        self::assertSame('zh-Hans', $this->resolve('/', new User(), 'zh-CN,zh;q=0.9'));
    }

    public function testABrowserWithoutAnOfferedLanguageGetsTheSystemLocale(): void
    {
        ConfigRepository::init(
            [
                'johncms' => [
                    'lng'      => 'ru',
                    'lng_list' => ['en' => 'English', 'ru' => 'Russian'],
                ],
            ]
        );

        self::assertSame('ru', $this->resolve('/', new User(), 'de-DE,fr;q=0.8'));
    }

    public function testTheProfileAndTheSessionComeBeforeTheBrowser(): void
    {
        self::assertSame('ru', $this->resolve('/', $this->userWithLocale('ru'), 'en'));

        $this->session->set('lng', 'en');

        self::assertSame('en', $this->resolve('/', new User(), 'ru'));
    }

    public function testTheSystemLocaleIsTheFallback(): void
    {
        self::assertSame('en', $this->resolve('/', new User()));
    }

    /**
     * The body is never read: this also runs during boot, where an unparsable JSON payload used
     * to kill the whole request with an uncaught JsonException.
     */
    public function testTheBodyIsNotRead(): void
    {
        $request = Request::create('/', 'POST', ['setlng' => 'ru']);
        $stack = new RequestStack();
        $stack->push($request);

        self::assertSame('en', (new LocaleResolver($stack, $this->session, CurrentUserFactory::guest()))->resolve());
    }

    public function testResolvingWithoutARequestFails(): void
    {
        $resolver = new LocaleResolver(new RequestStack(), $this->session, CurrentUserFactory::guest());

        $this->expectException(RuntimeException::class);
        $resolver->resolve();
    }

    private function resolve(string $uri, User $user, ?string $acceptLanguage = null): string
    {
        $request = Request::create($uri);

        if ($acceptLanguage !== null) {
            $request->headers->set('Accept-Language', $acceptLanguage);
        }

        $stack = new RequestStack();
        $stack->push($request);

        return (new LocaleResolver($stack, $this->session, CurrentUserFactory::withProfile($user)))->resolve();
    }

    private function userWithLocale(string $locale): User
    {
        // The raw attribute, the way a row comes back from the database: assigning it would run
        // the cast and serialize the string a second time.
        $user = new User();
        $user->setRawAttributes(['set_user' => serialize(['lng' => $locale])]);

        return $user;
    }
}
