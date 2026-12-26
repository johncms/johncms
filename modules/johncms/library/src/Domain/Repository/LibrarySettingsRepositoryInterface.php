<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Repository;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Seo\MetaTags;

/**
 * The settings of the library.
 */
interface LibrarySettingsRepositoryInterface
{
    /** Whether the articles take new comments; those already written are read either way. */
    public function commentsEnabled(): bool;

    /** What the search engines are told of the main page of the library. */
    public function indexMeta(): MetaTags;

    /**
     * @throws ConfigWriteException
     */
    public function save(bool $commentsEnabled, MetaTags $indexMeta): void;
}
