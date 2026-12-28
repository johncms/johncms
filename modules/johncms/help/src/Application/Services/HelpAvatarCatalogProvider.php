<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Services;

use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Users\AvatarCatalogProviderInterface;

final readonly class HelpAvatarCatalogProvider implements AvatarCatalogProviderInterface
{
    public function __construct(private AvatarCatalogRepositoryInterface $catalog)
    {
    }

    public function avatarCatalogUrl(): string
    {
        return $this->catalog->hasVisibleAvatars() ? '/help/avatars/' : '';
    }
}
