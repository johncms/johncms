<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\VisitorSmilies;
use Johncms\Users\User;

/**
 * Changes the set of smilies a member keeps. Only the smilies the member may use now are kept, each
 * once and by its main code, whatever code it was picked by.
 */
final readonly class ChangeMySmiliesUseCase
{
    public const int MAX = 20;

    public function __construct(
        private CurrentUser $currentUser,
        private VisitorSmilies $smilies,
    ) {
    }

    /** @param list<string> $keys */
    public function add(array $keys): void
    {
        $this->save($this->keys($this->smilies->picked([...$this->keys($this->smilies->picked()), ...$keys])));
    }

    /** @param list<string> $keys */
    public function remove(array $keys): void
    {
        $this->save(array_values(array_diff($this->keys($this->smilies->picked()), $keys)));
    }

    /**
     * @param list<SmileyDTO> $smilies
     * @return list<string>
     */
    private function keys(array $smilies): array
    {
        return array_map(static fn (SmileyDTO $smiley): string => SmileyCodeFormat::toKey($smiley->code), $smilies);
    }

    /** @param list<string> $keys */
    private function save(array $keys): void
    {
        User::query()->where('id', $this->currentUser->id())->update(['smileys' => serialize(array_slice($keys, 0, self::MAX))]);
    }
}
