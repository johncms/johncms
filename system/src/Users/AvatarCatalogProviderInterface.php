<?php

declare(strict_types=1);

namespace Johncms\Users;

/**
 * How a module that keeps ready-made avatars offers them on the page where a member edits the
 * profile, without the profile knowing the module exists.
 */
interface AvatarCatalogProviderInterface
{
    /**
     * @return string Where an avatar is chosen; empty when there is nothing to choose from.
     */
    public function avatarCatalogUrl(): string;
}
