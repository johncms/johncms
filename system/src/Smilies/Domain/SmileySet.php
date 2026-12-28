<?php

declare(strict_types=1);

namespace Johncms\Smilies\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A category of the smilies.
 *
 * @property int $id
 * @property array<string, string> $names The name by the code of the language.
 * @property int $sort
 * @property bool $staff  Whether only the staff may use it.
 * @property bool $active Whether it is offered; the smilies of a hidden set are still drawn in the texts.
 * @property int|null $smilies_count Counted by the queries that list the sets.
 * @property-read Collection<int, Smiley> $smilies
 */
final class SmileySet extends Model
{
    protected $table = 'smiley_sets';

    protected $fillable = [
        'names',
        'sort',
        'staff',
        'active',
    ];

    protected $casts = [
        'names'         => 'array',
        'sort'          => 'integer',
        'staff'         => 'boolean',
        'active'        => 'boolean',
        'smilies_count' => 'integer',
    ];

    /** @return HasMany<Smiley, $this> */
    public function smilies(): HasMany
    {
        $smilies = $this->hasMany(Smiley::class, 'set_id');
        $smilies->orderBy('id');

        return $smilies;
    }
}
