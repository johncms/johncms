<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Johncms\Content\ContentRendererInterface;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;
use Twig\Markup;

/**
 * A file of the downloads. It is in one of three states: it waits for a moderator (type 3), it is
 * published, or a moderator has hidden it (active is not set).
 *
 * @property int         $id
 * @property int         $refid      The category, 0 for the main page of the downloads.
 * @property string      $dir        Folder on disk.
 * @property int         $time
 * @property string      $name       Name of the file on disk.
 * @property string|null $slug
 * @property string      $text       Text of the download link.
 * @property string      $rus_name   Title shown on the site.
 * @property int         $type       2 a file a moderator has decided on, 3 one waiting for them.
 * @property bool        $active     Not set for a file a moderator has hidden.
 * @property int         $user_id
 * @property int         $field      How many times it was downloaded.
 * @property string      $rate       Votes, "plus|minus".
 * @property string      $about
 * @property string      $desc
 * @property int         $comm_count
 * @property string|null $meta_title       Title for the search engines.
 * @property string|null $meta_description Description for the search engines.
 * @property DownloadCategory|null $category
 */
final class DownloadFile extends Model
{
    /** The files everybody sees: every listing of the site asks for them with this condition. */
    public const array PUBLISHED = ['download__files.type' => 2, 'download__files.active' => 1];

    protected $table = 'download__files';
    public $timestamps = false;

    protected $fillable = [
        'refid',
        'dir',
        'time',
        'name',
        'slug',
        'text',
        'rus_name',
        'type',
        'active',
        'user_id',
        'about',
        'desc',
        'meta_title',
        'meta_description',
    ];

    protected $casts = ['active' => 'boolean'];

    public function isPublished(): bool
    {
        return $this->type === 2 && $this->active;
    }

    /** Whether a moderator has taken the file away from the visitors; it is not in their queue. */
    public function isHidden(): bool
    {
        return ! $this->active;
    }

    /** Whether no moderator has decided on the file yet. */
    public function isAwaiting(): bool
    {
        return $this->type === 3 && $this->active;
    }

    public function metaTags(): MetaTags
    {
        return new MetaTags((string) $this->meta_title, (string) $this->meta_description);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DownloadCategory::class, 'refid');
    }

    /**
     * The description of the file, sanitized and with the media and the smilies rendered: markup
     * by contract, null when there is nothing to show.
     */
    public function getAboutHtmlAttribute(): ?Markup
    {
        // Resolved here rather than in the constructor: a listing hydrates a hundred rows and
        // only the ones actually shown ask for their description.
        return di(ContentRendererInterface::class)->renderOrNull((string) $this->about);
    }
}
