<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An additional file of a download, kept in the folder of its download.
 *
 * @property int    $id
 * @property int    $refid    The download it belongs to.
 * @property int    $time
 * @property string $name     Name of the file on disk.
 * @property string $rus_name Title shown on the site.
 * @property int    $size
 */
final class DownloadMoreFile extends Model
{
    protected $table = 'download__more';
    public $timestamps = false;

    protected $fillable = ['refid', 'time', 'name', 'rus_name', 'size'];
}
