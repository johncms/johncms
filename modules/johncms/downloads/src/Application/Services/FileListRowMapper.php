<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/** The rows of the list of the files in the panel, each with the menu of what can be done with it. */
final readonly class FileListRowMapper
{
    public function __construct(
        private FilePresenter $presenter,
        private AccessCheckerInterface $access,
    ) {
    }

    /**
     * @param Collection<int, DownloadFile> $files
     * @return list<array<string, mixed>>
     */
    public function map(Collection $files): array
    {
        $canMove = $this->access->allows(DownloadsPermissions::FILE_MOVE);
        $rows = [];

        foreach ($files as $file) {
            $presented = $this->presenter->present($file);
            $baseUrl = FileListControlsMapper::FILE_PATH . '/' . $file->id;

            $actions = [
                $this->action('get', $baseUrl, __('Edit'), 'pencil'),
                $this->action('get', $presented['detail_url'], d__('admin', 'Open on the site'), 'external-link'),
            ];
            if ($canMove) {
                $actions[] = $this->action('get', $baseUrl . '/move', __('Move File'), 'folder');
            }
            $actions[] = $this->action('get', $baseUrl . '/delete', __('Delete'), 'trash-2', danger: true, dialog: true);

            $rows[] = [
                'id'        => $file->id,
                'title'     => $file->rus_name,
                'name'      => $file->name,
                'section'   => (string) $file->category?->rus_name,
                'size'      => $presented['display_size'],
                'date'      => $presented['display_date'],
                'awaiting'  => (int) $file->type === 3,
                'edit_url'  => $baseUrl,
                'actions'   => $actions,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function action(string $method, string $url, string $title, string $icon, bool $danger = false, bool $dialog = false): array
    {
        return [
            'method' => $method,
            'url'    => $url,
            'title'  => $title,
            'icon'   => $icon,
            'danger' => $danger,
            'dialog' => $dialog,
            'fields' => [],
        ];
    }
}
