<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\System\i18n;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Auth\CurrentUser;
use RuntimeException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The language of the request being served: the ?setlng parameter, then what the visitor picked
 * earlier in this session, then the language of their profile, then the first language of their
 * browser the site offers, then the system default. A page whose address names its language
 * (Route::LOCALE_PARAMETER) overrides all of them: the kernel remembers it once the route is
 * matched, after this resolver has run.
 *
 * A service of its own rather than a step of TranslatorServiceFactory: the translator is shared
 * and outlives the request, so the locale has to be recomputed for every request instead of being
 * fixed at the moment the translator happens to be built.
 */
final readonly class LocaleResolver
{
    public function __construct(
        private RequestStack $requestStack,
        private Session $session,
        private CurrentUser $currentUser,
    ) {
    }

    public function resolve(): string
    {
        $config = config('johncms', []);
        $systemLocale = $config['lng'] ?? 'en';
        $localeList = $config['lng_list'] ?? [];

        // Read from the query only: reading the body would decode a JSON payload, and an
        // unparsable one would answer a language question with an exception.
        $requestedLocale = $this->request()->query->getString('setlng') ?: null;

        if ($requestedLocale !== null && $this->remember($requestedLocale)) {
            return $requestedLocale;
        }

        if ($this->session->has('lng') && array_key_exists($this->session->get('lng'), $localeList)) {
            return $this->session->get('lng');
        }

        $userLocale = $this->currentUser->user()->config->lng;

        if (array_key_exists($userLocale, $localeList)) {
            $this->session->set('lng', $userLocale);

            return $userLocale;
        }

        $browserLocale = $this->browserLocale($localeList);

        if ($browserLocale !== null) {
            return $browserLocale;
        }

        return $systemLocale;
    }

    /**
     * Whether the language of this visitor comes from their browser: nothing they chose — by a
     * link, in this session or in their profile — decides it. A choice is always in the session
     * once resolve() has run, so the answer is read there. A cache that keeps such a page has to
     * keep one per Accept-Language.
     */
    public function followsBrowser(): bool
    {
        $locale = $this->session->get('lng');

        return ! is_string($locale) || ! array_key_exists($locale, config('johncms.lng_list', []));
    }

    /**
     * Keeps the visitor's choice for the rest of the session, so that the requests that follow
     * resolve to it. A locale the site does not have is refused and leaves the session untouched.
     */
    public function remember(string $locale): bool
    {
        if (! array_key_exists($locale, config('johncms.lng_list', []))) {
            return false;
        }

        $this->session->set('lng', $locale);

        return true;
    }

    /**
     * The first language of the Accept-Language header, in the order of preference the browser
     * gives, that the site offers. The region counts only where it tells the script: zh-TW and
     * zh-CN are read in different scripts, so they open different languages of the site, while
     * pt-PT opens the Portuguese the site has. Nothing is stored, so a visitor who changes the
     * language of their system sees the site follow it.
     *
     * @param array<string, mixed> $localeList
     */
    private function browserLocale(array $localeList): ?string
    {
        foreach ($this->request()->getLanguages() as $language) {
            $code = BrowserLanguage::toLocale($language);

            if (array_key_exists($code, $localeList)) {
                return $code;
            }
        }

        return null;
    }

    private function request(): Request
    {
        $request = $this->requestStack->getCurrentRequest();

        if (! $request instanceof Request) {
            throw new RuntimeException('No request is being served: the request stack is empty.');
        }

        return $request;
    }
}
