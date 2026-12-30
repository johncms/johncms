<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\SmileyPicker;
use Johncms\Smilies\SmileySetDTO;
use Johncms\Smilies\VisitorSmilies;

/** The catalogue of the smilies: the sets the visitor may use, those of the staff for the staff. */
final readonly class GetUserSmiliesUseCase
{
    private const int PREVIEWS = 6;

    public function __construct(
        private CurrentUser $currentUser,
        private VisitorSmilies $smilies,
    ) {
    }

    /**
     * Each set with a few of its smilies.
     *
     * @return list<array{url: string, name: string, count: int, previews: list<string>}>
     */
    public function sets(): array
    {
        $sets = [];
        foreach ($this->smilies->sets() as $set) {
            if ($set->id === SmileyPicker::OWN) {
                continue;
            }
            $sets[] = [
                'url'      => '/help/smilies/' . $set->id . '/',
                'name'     => $set->title,
                'count'    => count($set->smilies),
                'previews' => array_map(static fn (SmileyDTO $smiley): string => $smiley->stillUrl(), array_slice($set->smilies, 0, self::PREVIEWS)),
            ];
        }

        return $sets;
    }

    /** Null when there is no such set, or it is not for the visitor. */
    public function set(int $id): ?SmileySetDTO
    {
        return array_find($this->smilies->sets(), static fn (SmileySetDTO $set): bool => $set->id === (string) $id);
    }

    public function userSmiliesCount(): int
    {
        return count($this->smilies->picked());
    }

    /** Whether the visitor sees smilies the CMS ships: their licence asks to name the author. */
    public function hasShipped(): bool
    {
        return array_any(
            $this->smilies->sets(),
            static fn (SmileySetDTO $set): bool => array_any($set->smilies, static fn (SmileyDTO $smiley): bool => $smiley->still !== null),
        );
    }

    /** @return list<array{can_add: bool, key: string, code: string, alias: string, picture: string, motion: string}> */
    public function getPage(SmileySetDTO $set, int $limit, int $offset): array
    {
        $picked = array_map(static fn (SmileyDTO $smiley): string => $smiley->code, $this->smilies->picked());

        return array_map(
            fn (SmileyDTO $smiley): array => [
                'can_add' => $this->currentUser->isValid() && ! in_array($smiley->code, $picked, true),
                'key'     => SmileyCodeFormat::toKey($smiley->code),
                'code'    => $smiley->code,
                'alias'   => $smiley->aliases[0] ?? '',
                'picture' => $smiley->stillUrl(),
                'motion'  => $smiley->still === null ? '' : $smiley->url,
            ],
            array_slice($set->smilies, $offset, $limit),
        );
    }
}
