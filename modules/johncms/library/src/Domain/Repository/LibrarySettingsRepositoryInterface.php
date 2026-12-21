<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Domain\Repository;

use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;

/**
 * The settings of the library.
 */
interface LibrarySettingsRepositoryInterface
{
    /** Whether the articles take new comments; those already written are read either way. */
    public function commentsEnabled(): bool;

    /**
     * @throws ConfigWriteException
     */
    public function saveCommentsEnabled(bool $enabled): void;
}
