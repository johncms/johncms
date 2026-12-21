<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Services\ScreenService;
use Johncms\Users\Repository\UserRepositoryInterface;
use Johncms\Users\User;

/**
 * The rows of the list of the files in the panel, each with the menu of what can be done with it,
 * and a file waiting for a moderator with a button to accept it at once. A row is recognised by
 * its picture: the file itself when it is one, else its first screenshot, else the icon of its type.
 */
final readonly class FileListRowMapper
{
    public function __construct(
        private FilePresenter $presenter,
        private AccessCheckerInterface $access,
        private UserRepositoryInterface $users,
    ) {
    }

    /**
     * @param Collection<int, DownloadFile> $files
     * @param array<int, string>            $sectionPaths Every section by its id, named by its path.
     * @param string                        $backUrl      The list as it is, where publishing or
     *                                                    hiding a file leads back.
     * @return list<array<string, mixed>>
     */
    public function map(Collection $files, array $sectionPaths, string $backUrl): array
    {
        $canMove = $this->access->allows(DownloadsPermissions::FILE_MOVE);
        $authors = $this->users->findMany(array_values(array_unique(array_filter(
            $files->map(static fn (DownloadFile $file): int => (int) $file->user_id)->all()
        ))));
        $rows = [];

        foreach ($files as $file) {
            $presented = $this->presenter->present($file);
            $baseUrl = FileListControlsMapper::FILE_PATH . '/' . $file->id;
            $awaiting = $file->isAwaiting();
            $publish = $file->isPublished()
                ? null
                : $this->action('post', $baseUrl . '/accept', $awaiting ? __('Accept') : __('Publish'), 'check', fields: ['back' => $backUrl]);
            $hide = $file->isHidden()
                ? null
                : $this->action('post', $baseUrl . '/hide', $awaiting ? __('Hide') : __('Unpublish'), 'eye-off', fields: ['back' => $backUrl]);

            $actions = [
                $this->action('get', $baseUrl, __('Edit'), 'pencil'),
                $this->action('get', $presented['detail_url'], d__('admin', 'Open on the site'), 'external-link'),
            ];
            // A file of the queue has a button of its own to accept it; hiding declines it.
            $actions[] = $hide ?? $publish;
            if ($canMove) {
                $actions[] = $this->action('get', $baseUrl . '/move', __('Move File'), 'folder');
            }
            $actions[] = $this->action('get', $baseUrl . '/delete', __('Delete'), 'trash-2', danger: true, dialog: true);

            $section = (int) $file->refid;

            $rows[] = [
                'id'          => $file->id,
                'title'       => $file->rus_name,
                'name'        => $file->name,
                'section'     => $sectionPaths[$section] ?? (string) $file->category?->rus_name,
                'section_url' => isset($sectionPaths[$section]) ? FileListControlsMapper::PATH . '?section=' . $section : '',
                'size'        => $presented['display_size'],
                'date'        => $presented['display_date'],
                'downloads'   => (int) $file->field,
                'thumb'       => $this->thumb($file, $presented['type_icon']),
                'icon'        => $presented['type_icon'],
                'author'      => $this->author($authors[(int) $file->user_id] ?? null),
                'awaiting'    => $awaiting,
                'hidden'      => $file->isHidden(),
                'accept'      => $awaiting ? $publish : null,
                'publish'     => $publish,
                'hide'        => $hide,
                'edit_url'    => $baseUrl,
                'actions'     => $actions,
            ];
        }

        return $rows;
    }

    /** The address of the preview of the file; empty when it has no picture to show. */
    private function thumb(DownloadFile $file, string $typeIcon): string
    {
        if ($typeIcon === 'file-image') {
            // The time of the file in the address: a new version is not hidden by the cache of the browser.
            return '/downloads/preview/' . $file->id . '?v=' . (int) @filemtime($file->dir . '/' . $file->name);
        }

        return ScreenService::getScreens($file->id)[0]['preview'] ?? '';
    }

    /**
     * Who uploaded the file, leading to the list of what they uploaded; null for an account that is
     * gone or a file added from the disk without one.
     *
     * @return array{id: int, name: string, url: string}|null
     */
    private function author(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        return [
            'id'   => (int) $user->id,
            'name' => (string) $user->name,
            'url'  => FileListControlsMapper::PATH . '?author=' . $user->id,
        ];
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function action(
        string $method,
        string $url,
        string $title,
        string $icon,
        bool $danger = false,
        bool $dialog = false,
        array $fields = [],
    ): array {
        return [
            'method' => $method,
            'url'    => $url,
            'title'  => $title,
            'icon'   => $icon,
            'danger' => $danger,
            'dialog' => $dialog,
            'fields' => $fields,
        ];
    }
}
