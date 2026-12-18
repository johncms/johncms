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

use InvalidArgumentException;

/**
 * Where an account came from, as it is stored in users.registered_via.
 *
 * The list is open: the core knows the form, the services, the installer and an API, and a module
 * that creates accounts its own way names its own source. Built here rather than by hand, so the
 * same source is never written two ways.
 */
final readonly class RegistrationSource
{
    public const string FORM = 'form';
    public const string INSTALL = 'install';
    public const string API = 'api';

    /** Set in front of the key of the service, so a key can never be read as another source. */
    private const string PROVIDER_PREFIX = 'oauth:';

    /** The width of the column. */
    private const int MAX_LENGTH = 64;

    private function __construct(public string $value)
    {
    }

    public static function form(): self
    {
        return new self(self::FORM);
    }

    public static function install(): self
    {
        return new self(self::INSTALL);
    }

    /**
     * @param string|null $client The application that asked for the account, when there are several.
     */
    public static function api(?string $client = null): self
    {
        return self::of($client === null ? self::API : self::API . ':' . $client);
    }

    /**
     * @param string $key The key of the service, such as github.
     */
    public static function provider(string $key): self
    {
        return self::of(self::PROVIDER_PREFIX . $key);
    }

    /**
     * A source of a module's own, or one read back from the column.
     */
    public static function of(string $value): self
    {
        if ($value === '' || mb_strlen($value) > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('A registration source is 1 to %d characters long, "%s" given.', self::MAX_LENGTH, $value));
        }

        return new self($value);
    }

    /**
     * The key of the service the account was made through, or null when it came another way.
     */
    public function providerKey(): ?string
    {
        return $this->after(self::PROVIDER_PREFIX);
    }

    /**
     * The application that asked an API for the account, or null when it came another way or
     * through an API that named none.
     */
    public function apiClient(): ?string
    {
        return $this->after(self::API . ':');
    }

    private function after(string $prefix): ?string
    {
        return str_starts_with($this->value, $prefix) ? substr($this->value, strlen($prefix)) : null;
    }
}
