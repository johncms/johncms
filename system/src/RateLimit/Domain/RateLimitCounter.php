<?php

declare(strict_types=1);

namespace Johncms\RateLimit\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * The counter of a rate limit: the actions a key took in its current window.
 *
 * @property int    $id
 * @property string $key
 * @property int    $hits
 * @property int    $until The end of the window, a Unix time.
 */
final class RateLimitCounter extends Model
{
    public $timestamps = false;

    protected $table = 'rate_limits';

    protected $fillable = [
        'key',
        'hits',
        'until',
    ];

    protected $casts = [
        'id'    => 'integer',
        'hits'  => 'integer',
        'until' => 'integer',
    ];
}
