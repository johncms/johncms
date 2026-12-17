<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Users;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\System\i18n\Translator;
use Johncms\Utils\PlainTextFormatter;
use Twig\Markup;

/**
 * Renders a human readable link for the page a user is currently on.
 *
 * The modules are asked first, each about the addresses of its own (VisitorPlaceProviderInterface);
 * what none of them claims is looked up in the dictionary of places.
 */
final class UserPlaceFormatter implements UserPlaceFormatterInterface
{
    /**
     * The dictionary per locale: its labels are translated when the file is read, and a shared
     * service outlives the locale of one request.
     *
     * @var array<string, array<string, string>>
     */
    private array $places = [];

    /**
     * @param iterable<VisitorPlaceProviderInterface> $providers
     */
    public function __construct(
        private readonly AccessCheckerInterface $accessChecker,
        private readonly Translator $translator,
        private readonly iterable $providers,
    ) {
    }

    public function format(?string $place): Markup
    {
        foreach ($this->providers as $provider) {
            $described = $provider->describe((string) $place);

            if ($described !== null) {
                return $described;
            }
        }

        $place = rtrim((string) $place, '/');
        if ($place === '') {
            $place = '/';
        }

        $homeUrl = (string) config('johncms.homeurl', '');
        $places = $this->getPlaces();

        if (array_key_exists($place, $places)) {
            return $this->markup(str_replace('#home#', $homeUrl, $places[$place]));
        }

        $pathWithoutQuery = explode('?', $place)[0];
        if (array_key_exists($pathWithoutQuery, $places)) {
            return $this->markup(str_replace('#home#', $homeUrl, $places[$pathWithoutQuery]));
        }

        // Only the staff are told which page exactly: everybody else gets the home page behind
        // a "somewhere on the site" link.
        $url = $homeUrl . ($this->accessChecker->allows(CorePermissions::USERS_ORIGIN_VIEW) ? $place : '') . '/';

        return $this->markup(
            '<a href="' . PlainTextFormatter::escape($url) . '">'
            . d__('system', 'Somewhere on the site')
            . '</a>'
        );
    }

    private function markup(string $html): Markup
    {
        return new Markup($html, 'UTF-8');
    }

    /**
     * @return array<string, string>
     */
    private function getPlaces(): array
    {
        $locale = $this->translator->getLocale();
        if (isset($this->places[$locale])) {
            return $this->places[$locale];
        }

        $places = require CONFIG_PATH . 'places.global.php';

        $localFile = CONFIG_PATH . 'places.local.php';
        if (is_file($localFile)) {
            $places = array_merge($places, require $localFile);
        }

        $this->places[$locale] = $places;

        return $places;
    }
}
