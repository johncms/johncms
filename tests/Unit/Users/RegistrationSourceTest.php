<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use InvalidArgumentException;
use Johncms\Users\RegistrationSource;
use PHPUnit\Framework\TestCase;

/**
 * The value stored in users.registered_via. A service and an API are told apart by the prefix,
 * so the key of a service can never be read as another source.
 */
final class RegistrationSourceTest extends TestCase
{
    public function testTheSourcesOfTheCoreAreStoredUnderTheirNames(): void
    {
        self::assertSame('form', RegistrationSource::form()->value);
        self::assertSame('install', RegistrationSource::install()->value);
        self::assertSame('api', RegistrationSource::api()->value);
        self::assertSame('api:mobile', RegistrationSource::api('mobile')->value);
        self::assertSame('oauth:github', RegistrationSource::provider('github')->value);
    }

    public function testTheServiceIsReadBack(): void
    {
        self::assertSame('github', RegistrationSource::of('oauth:github')->providerKey());
        self::assertNull(RegistrationSource::form()->providerKey());
        // A source of a module's own that merely looks alike is not a service.
        self::assertNull(RegistrationSource::of('oauthless')->providerKey());
    }

    public function testTheClientOfAnApiIsReadBack(): void
    {
        self::assertSame('mobile', RegistrationSource::of('api:mobile')->apiClient());
        self::assertNull(RegistrationSource::api()->apiClient());
        self::assertNull(RegistrationSource::provider('github')->apiClient());
    }

    public function testAValueTheColumnCannotHoldIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RegistrationSource::api(str_repeat('x', 64));
    }

    public function testAnEmptyValueIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RegistrationSource::of('');
    }
}
