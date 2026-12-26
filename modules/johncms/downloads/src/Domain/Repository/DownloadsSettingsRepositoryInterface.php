<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\Repository;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;

/**
 * The settings of the downloads.
 */
interface DownloadsSettingsRepositoryInterface
{
    /** Whether the members read and write comments on the files. */
    public function commentsEnabled(): bool;

    /** What the search engines are told of the main page of the downloads. */
    public function indexMeta(): MetaTags;

    /**
     * @throws ConfigWriteException
     */
    public function save(bool $commentsEnabled, MetaTags $indexMeta): void;
}
