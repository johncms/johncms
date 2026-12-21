<?php

declare(strict_types=1);

namespace Tests\Functional\Auth;

use Dom\HTMLDocument;
use Tests\Functional\FunctionalTestCase;

final class LoginPageTest extends FunctionalTestCase
{
    public function testTheKeyboardGoesFromTheLoginStraightToThePassword(): void
    {
        $page = HTMLDocument::createFromString((string) $this->handleRequest('/login/')->getContent(), LIBXML_NOERROR);

        $order = [];
        foreach ($page->querySelectorAll('.site-auth__form input:not([type="hidden"]), .site-auth__form a') as $element) {
            self::assertFalse($element->hasAttribute('tabindex'));
            $order[] = $element->getAttribute('name') ?? $element->getAttribute('href');
        }

        self::assertSame(['n', 'p', '/password-recovery', 'remember'], $order);
    }
}
