<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyCode;
use Johncms\Smilies\Domain\SmileySet;

/** Sets of smilies as the repository reads them, for a test without a database. */
final class SmileySetFactory
{
    /**
     * @param list<array{0: string, 1: list<string>, hidden?: bool}> $smilies The picture and the codes, the main one first.
     */
    public static function make(int $id, string $name, array $smilies, bool $staff = false, bool $active = true): SmileySet
    {
        $set = (new SmileySet())->forceFill(['id' => $id, 'names' => ['en' => $name], 'staff' => $staff, 'active' => $active]);
        $models = [];
        foreach ($smilies as $number => $smiley) {
            $model = (new Smiley())->forceFill([
                'id'     => $id * 100 + $number,
                'set_id' => $id,
                'path'   => $smiley[0],
                'active' => ! ($smiley['hidden'] ?? false),
            ]);
            $codes = [];
            foreach ($smiley[1] as $position => $code) {
                $codes[] = (new SmileyCode())->forceFill(['code' => $code, 'main' => $position === 0]);
            }
            $models[] = $model->setRelation('codes', new Collection($codes));
        }

        return $set->setRelation('smilies', new Collection($models));
    }
}
