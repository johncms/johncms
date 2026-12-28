<?php

declare(strict_types=1);

namespace Johncms\Smilies\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A smiley: a picture and the codes it is drawn for.
 *
 * @property int $id
 * @property int $set_id
 * @property string $path
 * @property bool $active Whether it is offered; a hidden smiley is still drawn in the texts.
 * @property-read Collection<int, SmileyCode> $codes The main one first.
 */
final class Smiley extends Model
{
    protected $table = 'smilies';

    protected $fillable = [
        'set_id',
        'path',
        'active',
    ];

    protected $casts = [
        'set_id' => 'integer',
        'active' => 'boolean',
    ];

    /** @return HasMany<SmileyCode, $this> */
    public function codes(): HasMany
    {
        $codes = $this->hasMany(SmileyCode::class, 'smiley_id');
        $codes->orderByDesc('main')->orderBy('id');

        return $codes;
    }

    /** The code the editor inserts. */
    public function mainCode(): string
    {
        return $this->codes->first()->code ?? '';
    }

    /** @return list<string> The other codes: the former ones, and those the administrator added. */
    public function otherCodes(): array
    {
        return array_values($this->codes->slice(1)->map(static fn (SmileyCode $code): string => $code->code)->all());
    }
}
