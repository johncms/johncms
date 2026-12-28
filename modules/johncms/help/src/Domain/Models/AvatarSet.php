<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Domain\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A set of the catalogue of avatars.
 *
 * @property int $id
 * @property array<string, string> $names The name by the code of the language.
 * @property int $sort
 * @property bool $active Whether the members see it.
 * @property int|null $avatars_count Counted by the queries that list the sets.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class AvatarSet extends Model
{
    protected $table = 'help_avatar_sets';

    protected $fillable = [
        'names',
        'sort',
        'active',
    ];

    protected $casts = [
        'names'         => 'array',
        'sort'          => 'integer',
        'active'        => 'boolean',
        'avatars_count' => 'integer',
    ];

    /** @return HasMany<Avatar, $this> */
    public function avatars(): HasMany
    {
        return $this->hasMany(Avatar::class, 'set_id');
    }
}
