<?php

/**
 * Fails when shipped code imports a class the release does not have: one of a package that is
 * only in require-dev, for example. Run in the root of a release, after `composer install --no-dev`:
 *
 *     php check-imports.php < /dev/null
 */

declare(strict_types=1);

// Absent on purpose: the S3 disk asks its owner to install the packages, and the hooks of Composer
// run inside Composer.
const OPTIONAL = ['Aws\\', 'League\\Flysystem\\AwsS3V3\\', 'Composer\\Installer\\', 'Composer\\Package\\'];

$loader = require getcwd() . '/vendor/autoload.php';
$missing = [];
$checked = 0;

foreach (['config', 'modules', 'public/install', 'system'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        // Imports stand at the beginning of a line; "use" of a trait or a closure does not.
        preg_match_all('/^use ([A-Za-z_][\w\\\\]*)(?: as \w+)?;/m', (string) file_get_contents($file->getPathname()), $matches);

        foreach ($matches[1] as $class) {
            $checked++;

            if (array_any(OPTIONAL, static fn (string $prefix): bool => str_starts_with($class, $prefix))) {
                continue;
            }

            // Looked up rather than loaded: loading would run the code of every file.
            if ($loader->findFile($class) === false && ! class_exists($class, false) && ! interface_exists($class, false)) {
                $missing[$class][] = $file->getPathname();
            }
        }
    }
}

foreach ($missing as $class => $files) {
    fwrite(STDERR, $class . ' is not in the release, but is used in ' . implode(', ', $files) . PHP_EOL);
}

if ($checked === 0) {
    fwrite(STDERR, 'No imports were found: run this in the root of a release.' . PHP_EOL);
}

exit($missing === [] && $checked > 0 ? 0 : 1);
