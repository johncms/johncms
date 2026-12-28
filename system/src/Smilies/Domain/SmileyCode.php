<?php

declare(strict_types=1);

namespace Johncms\Smilies\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $smiley_id
 * @property string $code
 * @property string $hash SHA-1 of the code: the column of the code compares without the case.
 * @property bool $main   The code the editor inserts.
 */
final class SmileyCode extends Model
{
    public $timestamps = false;

    protected $table = 'smiley_codes';

    protected $fillable = [
        'smiley_id',
        'code',
        'hash',
        'main',
    ];

    protected $casts = [
        'smiley_id' => 'integer',
        'main'      => 'boolean',
    ];
}
