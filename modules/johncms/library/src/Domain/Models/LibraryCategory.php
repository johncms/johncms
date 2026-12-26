<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Seo\MetaTags;

class LibraryCategory extends Model
{
    protected $table = 'library_cats';

    public $timestamps = false;

    protected $fillable = [
        'parent',
        'name',
        'slug',
        'description',
        'dir',
        'pos',
        'user_add',
        'meta_title',
        'meta_description',
    ];

    public function metaTags(): MetaTags
    {
        return new MetaTags((string) $this->getAttribute('meta_title'), (string) $this->getAttribute('meta_description'));
    }

    public function getUrlAttribute(): string
    {
        return di(LibraryCategoryPathService::class)->getCategoryUrl($this);
    }
}
