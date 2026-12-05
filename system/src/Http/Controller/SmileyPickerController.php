<?php

declare(strict_types=1);

namespace Johncms\Http\Controller;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\SmileyPicker;
use Johncms\Smilies\SmileySetDTO;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The smilies of the picker of the editor, asked for when the picker is first opened. A guest gets
 * the sets everyone may use, a member their own set first, the staff their smilies as well.
 */
final readonly class SmileyPickerController
{
    public function __construct(
        private SmileyPicker $picker,
        private CurrentUser $currentUser,
        private AccessCheckerInterface $accessChecker,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $own = $this->currentUser->isValid() && is_array($this->currentUser->user()->smileys)
            ? array_values(array_filter($this->currentUser->user()->smileys, is_string(...)))
            : [];

        $sets = $this->picker->sets(
            withAdminSmilies: $this->accessChecker->allows(CorePermissions::SMILIES_ADMIN_USE),
            own: $own,
        );

        return new JsonResponse([
            'sets' => array_map(
                static fn(SmileySetDTO $set): array => [
                    'id'      => $set->id,
                    'title'   => $set->title,
                    'smilies' => array_map(
                        static fn(SmileyDTO $smiley): array => [
                            'code'    => $smiley->code,
                            'url'     => $smiley->path,
                            'aliases' => $smiley->aliases,
                        ],
                        $set->smilies,
                    ),
                ],
                $sets,
            ),
        ]);
    }
}
