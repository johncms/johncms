<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Support\Collection;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;

/**
 * The tree of the categories of the downloads for the panel: each category under its parent,
 * with how deep it stands and what can be done to it.
 */
final readonly class CategoryTreeRowMapper
{
    public function __construct(
        private DownloadCategoryPathService $paths,
    ) {
    }

    /**
     * @param Collection<int, DownloadCategory> $categories Every category, in the order of sort.
     * @return list<array<string, mixed>>
     */
    public function map(Collection $categories): array
    {
        $children = [];
        foreach ($categories as $category) {
            $children[(int) $category->refid][] = $category;
        }

        return $this->branch($children, 0, 0);
    }

    /**
     * Where a new category can go: the top level and every category, by its path.
     *
     * @param Collection<int, DownloadCategory> $categories Every category, in the order of sort.
     * @return list<array{id: int, title: string}>
     */
    public function parentOptions(Collection $categories): array
    {
        $children = [];
        foreach ($categories as $category) {
            $children[(int) $category->refid][] = $category;
        }

        return [['id' => 0, 'title' => __('Top level')], ...$this->paths($children, 0, '')];
    }

    /**
     * @param array<int, list<DownloadCategory>> $children
     * @return list<array{id: int, title: string}>
     */
    private function paths(array $children, int $parent, string $prefix): array
    {
        $options = [];

        foreach ($children[$parent] ?? [] as $category) {
            $title = $prefix . $category->rus_name;
            $options[] = ['id' => $category->id, 'title' => $title];
            array_push($options, ...$this->paths($children, $category->id, $title . ' / '));
        }

        return $options;
    }

    /**
     * @param array<int, list<DownloadCategory>> $children
     * @return list<array<string, mixed>>
     */
    private function branch(array $children, int $parent, int $depth): array
    {
        $rows = [];
        $level = $children[$parent] ?? [];
        $last = count($level) - 1;

        foreach ($level as $position => $category) {
            $rows[] = $this->row($category, $depth, $position === 0, $position === $last, isset($children[$category->id]));
            array_push($rows, ...$this->branch($children, $category->id, $depth + 1));
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DownloadCategory $category, int $depth, bool $first, bool $last, bool $hasChildren): array
    {
        $baseUrl = '/admin/downloads/categories/' . $category->id;

        $actions = [
            $this->action('get', $baseUrl . '/edit', __('Edit'), 'pencil'),
            $this->action('get', '/admin/downloads/categories/new?parent=' . $category->id, __('Add subsection'), 'folder-plus'),
        ];
        if (! $first) {
            $actions[] = $this->action('post', $baseUrl . '/order', __('Up'), 'chevron-up', fields: ['direction' => 'up']);
        }
        if (! $last) {
            $actions[] = $this->action('post', $baseUrl . '/order', __('Down'), 'chevron-down', fields: ['direction' => 'down']);
        }
        $actions[] = $this->action('get', $this->paths->getCategoryUrl($category), d__('admin', 'Open on the site'), 'external-link');
        $actions[] = $this->action('get', '/admin/downloads/maintenance?section=' . $category->id, __('Scan section'), 'folder');
        $actions[] = $this->action('get', '/admin/downloads/maintenance/' . $category->id . '/import', __('Import a file here'), 'download');
        $actions[] = $this->action('get', $baseUrl . '/delete', __('Delete'), 'trash-2', danger: true, dialog: true);

        return [
            'id'           => $category->id,
            'title'        => $category->rus_name,
            'description'  => (string) $category->desc,
            'folder'       => $category->name,
            'depth'        => $depth,
            'has_children' => $hasChildren,
            'files'        => (int) $category->total,
            'uploads'      => (bool) $category->field,
            'edit_url'     => $baseUrl . '/edit',
            // The name of a section opens its files: that is what is looked for in it most.
            'files_url'    => FileListControlsMapper::PATH . '?section=' . $category->id,
            'actions'      => $actions,
        ];
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function action(string $method, string $url, string $title, string $icon, bool $danger = false, bool $dialog = false, array $fields = []): array
    {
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
