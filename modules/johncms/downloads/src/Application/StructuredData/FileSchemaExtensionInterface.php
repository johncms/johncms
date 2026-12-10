<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\StructuredData;

use Johncms\Modules\Downloads\Application\DTO\FileSchemaContextDTO;

/**
 * Lets a module say more of a file than the downloads know: a site that publishes its own
 * software turns the neutral CreativeWork of its releases into a SoftwareApplication.
 *
 * The downloads cannot tell a release from a song or a picture, so they describe every file
 * neutrally and leave the rest to the module that knows. Tag the implementation with
 * `johncms.downloads.file_schema`; every one of them sees the node the previous one returned.
 */
interface FileSchemaExtensionInterface
{
    /**
     * @param array<string, mixed> $node The schema.org node of the file, without `@context`.
     * @return array<string, mixed> The node to print; the one given when the file is not of this module.
     */
    public function extend(array $node, FileSchemaContextDTO $file): array;
}
