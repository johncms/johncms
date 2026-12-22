<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Profile;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Content\DescriptionExcerpt;
use Johncms\Modules\Downloads\Application\Services\DownloadFilePathService;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\Services\FileCover;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;
use Johncms\View\Profile\PublicProfileBlock;
use Johncms\View\Profile\PublicProfileList;
use Johncms\View\Profile\PublicProfileProviderInterface;

/**
 * The files of a member in the card guests see.
 */
final readonly class DownloadsPublicProfileProvider implements PublicProfileProviderInterface
{
    private const int FILES = 6;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private DownloadFileRepositoryInterface $files,
        private DownloadFilePathService $paths,
        private FileCover $cover,
        private DateFormatterInterface $dates,
        private DescriptionExcerpt $excerpt,
    ) {
    }

    public function publicProfile(int $userId): ?PublicProfileBlock
    {
        if (! $this->accessChecker->allows(DownloadsPermissions::VIEW)) {
            return null;
        }

        $links = [];
        foreach ($this->files->getUserFiles($userId, self::FILES, 0) as $file) {
            $links[] = [
                'title' => $file->rus_name,
                'url'   => $this->paths->getFileUrl($file),
                'date'  => $this->dates->day($file->time),
                'text'  => $this->excerpt->of((string) $file->about),
                'image' => $this->cover->image($file),
                'icon'  => $this->cover->icon($file),
            ];
        }
        if ($links === []) {
            return null;
        }

        $count = $this->files->countUserFiles($userId);

        return new PublicProfileBlock(
            written: $count,
            figures: [
                [
                    'label' => dn__('downloads', 'file in the downloads', 'files in the downloads', $count),
                    'short' => dn__('downloads', 'file', 'files', $count),
                    'count' => $count,
                ],
            ],
            lists:   [
                new PublicProfileList(
                    title:  d__('downloads', 'Files in the downloads'),
                    icon:   'download',
                    links:  $links,
                    allUrl: $count > self::FILES ? '/downloads/user-files/' . $userId . '/' : '',
                    total:  $count,
                ),
            ],
            weight:  30,
        );
    }
}
