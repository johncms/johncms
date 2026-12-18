<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

/**
 * One translation domain as the scanner sees it: where its strings are, and where its .pot goes.
 *
 * Paths are relative to the root of the site, so the references written into the template do not
 * depend on where the site is checked out.
 */
final readonly class ScanDomain
{
    /**
     * @param string       $name        The domain: the alias of a module, or system and install.
     * @param string       $target      The directory of its dictionaries, where the .pot is written.
     * @param list<string> $directories Scanned recursively for .php and .twig files.
     * @param list<string> $files       Scanned as they are.
     */
    public function __construct(
        public string $name,
        public string $target,
        public array $directories = [],
        public array $files = [],
    ) {
    }
}
