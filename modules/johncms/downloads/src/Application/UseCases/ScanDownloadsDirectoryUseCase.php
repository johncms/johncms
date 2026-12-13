<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\FileInfo;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Adds to the downloads what was put into its folders by hand: every folder becomes a category and
 * every file a download, under the folder it lies in. Names with characters a path should not have
 * are cleaned on disk first. With the extras, a screenshot (file.zip.png) and a description
 * (file.zip.txt) lying next to a file are taken along with it.
 */
final readonly class ScanDownloadsDirectoryUseCase
{
    public function __construct(
        private CurrentUser $currentUser,
    ) {
    }

    /**
     * @return array{categories: int, files: int, additional_files: int}
     */
    public function execute(string $scanDir, bool $withExtras): array
    {
        $knownPaths = [];
        $pathToId = [];
        $knownMoreFiles = [];

        DownloadFile::query()->each(function (DownloadFile $file) use (&$knownPaths, &$pathToId): void {
            $path = $file->dir . '/' . $file->name;
            $knownPaths[] = $path;
            $pathToId[$path] = $file->id;
        });

        DownloadCategory::query()->each(function (DownloadCategory $cat) use (&$knownPaths, &$pathToId): void {
            $knownPaths[] = $cat->dir;
            $pathToId[$cat->dir] = $cat->id;
        });

        DownloadMoreFile::query()->pluck('name')->each(function (string $name) use (&$knownMoreFiles): void {
            $knownMoreFiles[] = $name;
        });

        $ignoredFiles = ['name.dat', 'index.php'];
        $rawPaths = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($scanDir),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $fullPath => $splObject) {
            $filename = $splObject->getFilename();
            if (in_array($filename, $ignoredFiles, true) || str_starts_with($filename, '.')) {
                continue;
            }
            $rawPaths[] = $fullPath;
        }

        $addedCategories = 0;
        $addedFiles = 0;
        $addedMoreFiles = 0;

        if (empty($rawPaths)) {
            return ['categories' => 0, 'files' => 0, 'additional_files' => 0];
        }

        asort($rawPaths);
        $cleanPaths = array_map(static function (string $path): string {
            return (new FileInfo($path))->getCleanPath();
        }, $rawPaths);
        asort($cleanPaths);

        $oldDirs = [];
        $sort = time();

        foreach ($rawPaths as $key => $rawPath) {
            $cleanPath = $cleanPaths[$key];

            if ($cleanPath !== $rawPath) {
                if (is_dir($rawPath) && ! is_dir($cleanPath)) {
                    mkdir($cleanPath);
                    $oldDirs[] = $rawPath;
                } elseif (! file_exists($cleanPath)) {
                    if (copy($rawPath, $cleanPath)) {
                        unlink($rawPath);
                    }
                }
            }

            if (in_array($cleanPath, $knownPaths, true)) {
                continue;
            }

            $origParts = explode(DIRECTORY_SEPARATOR, $rawPath);

            if (is_dir($cleanPath)) {
                $name = basename($cleanPath);
                $origName = array_pop($origParts);
                $dir = dirname($cleanPath);
                $refid = (int) ($pathToId[$dir] ?? 0);

                $category = DownloadCategory::query()->create([
                    'refid'    => $refid,
                    'dir'      => $dir . '/' . $name,
                    'sort'     => $sort++,
                    'name'     => $name,
                    'field'    => 0,
                    'rus_name' => $origName,
                    'text'     => '',
                    'desc'     => '',
                ]);

                $pathToId[$dir . '/' . $name] = $category->id;
                $addedCategories++;
            } else {
                $name = basename($cleanPath);
                $origName = array_pop($origParts);

                if (preg_match('/^file(\d+)_/', $name)) {
                    if (! in_array($name, $knownMoreFiles, true)) {
                        $refid = (int) str_replace('file', '', explode('_', $name)[0]);
                        $linkName = mb_substr(
                            str_replace('file' . $refid . '_', __('Download') . ' ', $name),
                            0,
                            200
                        );

                        DownloadMoreFile::query()->create([
                            'refid'    => $refid,
                            'time'     => time(),
                            'name'     => $name,
                            'rus_name' => $linkName,
                            'size'     => filesize($cleanPath),
                        ]);

                        $addedMoreFiles++;
                    }
                } else {
                    $dir = dirname($cleanPath);
                    $refid = (int) ($pathToId[$dir] ?? 0);

                    $file = DownloadFile::query()->create([
                        'refid'    => $refid,
                        'dir'      => $dir,
                        'time'     => time(),
                        'name'     => $name,
                        'text'     => 'Download',
                        'rus_name' => $origName,
                        'type'     => 2,
                        'user_id'  => $this->currentUser->id(),
                        'about'    => '',
                        'desc'     => '',
                    ]);

                    if ($withExtras) {
                        $screensPath = \UPLOAD_PATH . 'downloads' . \DS . 'screen' . \DS;
                        $screenFile = null;
                        foreach (['.jpg', '.gif', '.png'] as $ext) {
                            if (is_file($cleanPath . $ext)) {
                                $screenFile = $cleanPath . $ext;
                                break;
                            }
                        }

                        if ($screenFile && mkdir($screensPath . $file->id, 0777, true)) {
                            @chmod($screensPath . $file->id, 0777);
                            @copy($screenFile, $screensPath . $file->id . '/' . str_replace($cleanPath, (string) $file->id, $screenFile));
                            unlink($screenFile);
                        }

                        if (is_file($cleanPath . '.txt')) {
                            @copy($cleanPath . '.txt', \UPLOAD_PATH . 'downloads' . \DS . 'about' . \DS . $file->id . '.txt');
                            unlink($cleanPath . '.txt');
                        }
                    }

                    $addedFiles++;
                }
            }
        }

        if (! empty($oldDirs)) {
            arsort($oldDirs);
            array_map('rmdir', $oldDirs);
        }

        return [
            'categories'       => $addedCategories,
            'files'            => $addedFiles,
            'additional_files' => $addedMoreFiles,
        ];
    }
}
