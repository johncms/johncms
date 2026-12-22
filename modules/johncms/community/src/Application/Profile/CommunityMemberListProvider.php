<?php

declare(strict_types=1);

namespace Johncms\Modules\Community\Application\Profile;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Community\Application\Services\CommunityPermissions;
use Johncms\View\Profile\MemberListProviderInterface;

final readonly class CommunityMemberListProvider implements MemberListProviderInterface
{
    public function __construct(private AccessCheckerInterface $accessChecker)
    {
    }

    public function memberList(): ?array
    {
        return $this->accessChecker->allows(CommunityPermissions::VIEW)
            ? ['name' => d__('community', 'Users'), 'url' => '/community/']
            : null;
    }
}
