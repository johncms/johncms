<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Domain\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A picture of the catalogue. A member who picks it gets a copy, so deleting it here takes the
 * avatar from nobody.
 *
 * @property int $id
 * @property int $set_id
 * @property string $path Path on the default disk.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class Avatar extends Model
{
    protected $table = 'help_avatars';

    protected $fillable = [
        'set_id',
        'path',
    ];

    protected $casts = [
        'set_id' => 'integer',
    ];
}
