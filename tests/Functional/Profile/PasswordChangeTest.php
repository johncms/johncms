<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Auth\Password\PasswordHasherInterface;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The owner changes their password in the account by the length registration asks for. Somebody
 * else's password is changed only in the panel.
 */
final class PasswordChangeTest extends FunctionalTestCase
{
    public function testAPasswordShorterThanSixCharactersIsRefused(): void
    {
        $owner = FunctionalUserFactory::create();

        $this->change($owner, 'abcde');

        self::assertSame($owner->password, User::query()->findOrFail($owner->id)->password);
    }

    public function testAPasswordOfSixCharactersIsAccepted(): void
    {
        $owner = FunctionalUserFactory::create();

        $this->change($owner, 'abcdef');

        self::assertTrue($this->container()->get(PasswordHasherInterface::class)->verify('abcdef', User::query()->findOrFail($owner->id)->password));
    }

    public function testAWrongOldPasswordIsRefused(): void
    {
        $owner = FunctionalUserFactory::create();

        $this->postForm('/profile/password', ['oldpass' => 'wrong-password', 'newpass' => 'abcdef', 'newconf' => 'abcdef'], $owner);

        self::assertSame($owner->password, User::query()->findOrFail($owner->id)->password);
    }

    public function testThePasswordOfAnotherMemberCannotBeChangedOnTheSite(): void
    {
        $member = FunctionalUserFactory::create();
        $supervisor = FunctionalUserFactory::createSupervisor();

        $response = $this->handleRequest('/profile/' . $member->id . '/password', cookies: $this->actingAs($supervisor));

        self::assertSame(404, $response->getStatusCode());
    }

    public function testASuccessfulChangeLeadsBackToTheAccount(): void
    {
        $owner = FunctionalUserFactory::create();

        $response = $this->postForm('/profile/password', ['oldpass' => FunctionalUserFactory::PASSWORD, 'newpass' => 'abcdef', 'newconf' => 'abcdef'], $owner);

        self::assertSame('/profile/account', $response->headers->get('Location'));
    }

    private function change(User $owner, string $password): void
    {
        $this->postForm('/profile/password', ['oldpass' => FunctionalUserFactory::PASSWORD, 'newpass' => $password, 'newconf' => $password], $owner);
    }
}
