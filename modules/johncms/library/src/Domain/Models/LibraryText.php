<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Seo\MetaTags;

/**
 * An article of the library. It is in one of three states: it waits for a moderator (premod is not
 * set), it is published, or a moderator has hidden it (active is not set).
 */
class LibraryText extends Model
{
    /** The articles everybody sees: every listing of the site asks for them with this condition. */
    public const array PUBLISHED = ['library_texts.premod' => 1, 'library_texts.active' => 1];

    protected $table = 'library_texts';

    public $timestamps = false;

    protected $fillable = [
        'cat_id',
        'name',
        'slug',
        'announce',
        'text',
        'uploader',
        'uploader_id',
        'count_views',
        'premod',
        'active',
        'comments',
        'time',
        'meta_title',
        'meta_description',
    ];

    public function metaTags(): MetaTags
    {
        return new MetaTags((string) $this->getAttribute('meta_title'), (string) $this->getAttribute('meta_description'));
    }

    public function isPublished(): bool
    {
        return $this->getAttribute('premod') && $this->getAttribute('active');
    }

    /** Whether a moderator has taken the article away from the readers; it is not in their queue. */
    public function isHidden(): bool
    {
        return ! $this->getAttribute('active');
    }

    /** Whether no moderator has decided on the article yet. */
    public function isAwaiting(): bool
    {
        return ! $this->isPublished() && ! $this->isHidden();
    }

    public function getUrlAttribute(): string
    {
        return di(LibraryArticlePathService::class)->getArticleUrl($this);
    }
}
