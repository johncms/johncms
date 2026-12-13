<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Exceptions;

use RuntimeException;

/**
 * A category of the downloads was not deleted: it still has subcategories, which go first.
 */
final class CategoryDeletionException extends RuntimeException
{
}
