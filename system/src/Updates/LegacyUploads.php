<?php

declare(strict_types=1);

namespace Johncms\Updates;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The uploads of 9.9 lay in upload/ at the root of the site, those of 10.0 lie in public/upload/.
 * The update reads them — the attachments of the messages go to a private disk — and takes a file
 * that was not moved for a lost one, so it has to know before it starts.
 */
final readonly class LegacyUploads
{
    /** Files the release itself puts into the folders. */
    private const array PLACEHOLDERS = ['.gitkeep', '.htaccess', 'index.php'];

    public function __construct(
        private string $legacyPath = ROOT_PATH . 'upload',
        private string $path = UPLOAD_PATH,
    ) {
    }

    /**
     * @param int $limit Enough to show what is missing; the folder may hold a hundred thousand files.
     * @return list<string> Files of the old folder the new one lacks, relative to it.
     */
    public function notMoved(int $limit = 5): array
    {
        if (! is_dir($this->legacyPath)) {
            return [];
        }

        $missing = [];
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->legacyPath, FilesystemIterator::SKIP_DOTS)
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if (! $file->isFile() || in_array($file->getFilename(), self::PLACEHOLDERS, true)) {
                continue;
            }

            $name = substr($file->getPathname(), strlen($this->legacyPath) + 1);

            if (! is_file(rtrim($this->path, '/\\') . DIRECTORY_SEPARATOR . $name)) {
                $missing[] = $name;

                if (count($missing) >= $limit) {
                    break;
                }
            }
        }

        return $missing;
    }
}
