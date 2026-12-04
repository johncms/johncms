<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Users\Repository\UserRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Where the link of a mention leads: /profile/@login, the login as it stands in the text, to the
 * profile of whoever holds it now. Resolved here, on the click, so a page with mentions costs no
 * query for them.
 */
final readonly class MentionProfileController
{
    public function __construct(private UserRepositoryInterface $users)
    {
    }

    public function __invoke(string $login): RedirectResponse
    {
        $user = $this->users->findByNameLat(strtolower($login));
        if ($user === null) {
            pageNotFound();
        }

        return new RedirectResponse('/profile/' . $user->id);
    }
}
