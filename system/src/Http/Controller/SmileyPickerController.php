<?php

declare(strict_types=1);

namespace Johncms\Http\Controller;

use Johncms\Http\CacheableJsonResponse;
use Johncms\Http\Request;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\SmileySetDTO;
use Johncms\Smilies\VisitorSmilies;

/**
 * The smilies of the editor: a guest gets the sets everyone may use, a member their own set
 * first, the staff their smilies as well.
 *
 * Asked for with the version of the list in the address. When it is the current one, the browser
 * may keep the answer for good: a changed list has another version, so another address. An old
 * version, from a page opened before the change, gets the list of now, kept by nobody.
 */
final readonly class SmileyPickerController
{
    private const int MAX_AGE = 31_536_000;

    public function __construct(
        private VisitorSmilies $smilies,
    ) {
    }

    public function __invoke(Request $request): CacheableJsonResponse
    {
        $response = new CacheableJsonResponse([
            'sets' => array_map(
                static fn(SmileySetDTO $set): array => [
                    'id'      => $set->id,
                    'title'   => $set->title,
                    'smilies' => array_map(
                        static fn(SmileyDTO $smiley): array => [
                            'code'    => $smiley->code,
                            'url'     => $smiley->url,
                            'still'   => $smiley->still,
                            'aliases' => $smiley->aliases,
                        ],
                        $set->smilies,
                    ),
                ],
                $this->smilies->sets(),
            ),
        ]);

        // Private: the list depends on who asks, so no shared cache may hand it to another.
        $response->setPrivate();
        if ($request->queryParam('v', '') === $this->smilies->version()) {
            $response->setMaxAge(self::MAX_AGE);
            $response->setImmutable();
        } else {
            $response->headers->addCacheControlDirective('no-cache');
        }

        return $response;
    }
}
