<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;

/**
 * The rows of the list of the files in the panel, each with the menu of what can be done with it,
 * and a file waiting for a moderator with a button to accept it at once.
 */
final readonly class FileListRowMapper
{
    public function __construct(
        private FilePresenter $presenter,
        private AccessCheckerInterface $access,
    ) {
    }

    /**
     * @param Collection<int, DownloadFile> $files
     * @param array<int, string>            $sectionPaths Every section by its id, named by its path.
     * @param string                        $backUrl      The list as it is, where accepting a file
     *                                                    leads back.
     * @return list<array<string, mixed>>
     */
    public function map(Collection $files, array $sectionPaths, string $backUrl): array
    {
        $canMove = $this->access->allows(DownloadsPermissions::FILE_MOVE);
        $rows = [];

        foreach ($files as $file) {
            $presented = $this->presenter->present($file);
            $baseUrl = FileListControlsMapper::FILE_PATH . '/' . $file->id;
            $awaiting = (int) $file->type === 3;

            $actions = [
                $this->action('get', $baseUrl, __('Edit'), 'pencil'),
                $this->action('get', $presented['detail_url'], d__('admin', 'Open on the site'), 'external-link'),
            ];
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
                'awaiting'    => $awaiting,
                'accept'      => $awaiting
                    ? $this->action('post', DownloadsAdminTabs::MODERATION_URL . '/' . $file->id . '/accept', __('Accept'), 'check', fields: ['back' => $backUrl])
                    : null,
                'edit_url'    => $baseUrl,
                'actions'     => $actions,
            ];
        }

        return $rows;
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
