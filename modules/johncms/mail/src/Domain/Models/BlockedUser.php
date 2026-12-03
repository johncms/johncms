<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Johncms\Users\User;

/**
 * A user that the owner of the row has put into the blacklist.
 *
 * The rows live in `cms_contact`, the table 9.x kept contacts in: the core reads it to keep a
 * blocked user from commenting on what belongs to the one who blocked them.
 *
 * @property int $id
 * @property int $user_id Who blocked.
 * @property int $from_id Who is blocked.
 * @property int $time    When.
 * @property bool $ban
 * @property-read User|null $blockedUser
 */
class BlockedUser extends Model
{
    protected $table = 'cms_contact';

    public $timestamps = false;

    protected $casts = [
        'ban'  => 'bool',
        'time' => 'int',
    ];

    protected $fillable = [
        'user_id',
        'from_id',
        'time',
        'ban',
    ];

    public function blockedUser(): HasOne
    {
        return $this->hasOne(User::class, 'id', 'from_id');
    }
}
