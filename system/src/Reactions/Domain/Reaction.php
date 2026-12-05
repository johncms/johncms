<?php

declare(strict_types=1);

namespace Johncms\Reactions\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * The reaction of a member on an object of a module: one per member and object.
 *
 * The time is kept in UTC.
 *
 * @property int    $id
 * @property string $subject_type
 * @property int    $subject_id
 * @property int    $user_id
 * @property string $reaction     The code of the smiley.
 * @property ?int   $owner_id     Who wrote the object; null for the reactions put before it was kept.
 * @property string $created_at
 */
final class Reaction extends Model
{
    public $timestamps = false;

    protected $table = 'reactions';

    protected $fillable = [
        'subject_type',
        'subject_id',
        'user_id',
        'reaction',
        'owner_id',
        'created_at',
    ];

    protected $casts = [
        'id'         => 'integer',
        'subject_id' => 'integer',
        'user_id'    => 'integer',
        'owner_id'   => 'integer',
    ];
}
