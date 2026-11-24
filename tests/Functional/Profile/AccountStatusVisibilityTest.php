<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Auth\Authorization\CorePermissions;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class AccountStatusVisibilityTest extends FunctionalTestCase
{
    public function testOnlyAuthorizedStaffSeeTheEmailConfirmationStatus(): void
    {
        $target = FunctionalUserFactory::create(['email_confirmed' => 0]);
        $visitor = FunctionalUserFactory::create();
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::USERS_UNCONFIRMED_VIEW]);
        $url = '/profile/' . $target->id;

        $this->withConfig(['johncms' => ['user_email_confirmation' => 1]], function () use ($url, $visitor, $moderator): void {
            $public = $this->handleRequest($url, cookies: $this->actingAs($visitor));
            self::assertSame(200, $public->getStatusCode());
            self::assertStringNotContainsString(d__('profile', 'E-mail address is not confirmed'), (string) $public->getContent());

            $staff = $this->handleRequest($url, cookies: $this->actingAs($moderator));
            self::assertSame(200, $staff->getStatusCode());
            self::assertStringContainsString(d__('profile', 'E-mail address is not confirmed'), (string) $staff->getContent());
        });
    }
}
