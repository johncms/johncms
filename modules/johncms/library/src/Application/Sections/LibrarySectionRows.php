<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Sections;

use Johncms\Modules\Library\Application\Articles\ArticleListControls;

/**
 * The tree of the sections of the library for the panel: each section under its parent, with how
 * deep it stands, what it holds and what can be done to it.
 */
final readonly class LibrarySectionRows
{
    /** Where the forms and the actions of a section live in the panel. */
    public const string BASE_URL = '/admin/library/sections';

    /** @return list<array<string, mixed>> */
    public function map(LibrarySectionTree $tree): array
    {
        return $this->branch($tree, 0, 0);
    }

    /** @return list<array<string, mixed>> */
    private function branch(LibrarySectionTree $tree, int $parent, int $depth): array
    {
        $rows = [];
        $level = $tree->children($parent);
        $last = count($level) - 1;

        foreach ($level as $position => $id) {
            $section = $tree->get($id);
            if ($section === null) {
                continue;
            }

            $rows[] = $this->row($tree, $section, $depth, $position === 0, $position === $last);
            array_push($rows, ...$this->branch($tree, $id, $depth + 1));
        }

        return $rows;
    }

    /**
     * @param array{id: int, parent: int, name: string, slug: string, description: string, dir: bool, user_add: bool} $section
     * @return array<string, mixed>
     */
    private function row(LibrarySectionTree $tree, array $section, int $depth, bool $first, bool $last): array
    {
        $id = $section['id'];
        $baseUrl = self::BASE_URL . '/' . $id;

        $actions = [$this->action('get', $baseUrl . '/edit', __('Edit'), 'pencil')];
        $actions[] = $section['dir']
            ? $this->action('get', self::BASE_URL . '/new?parent=' . $id, __('Add subsection'), 'folder-plus')
            : $this->action('get', '/library/article/create?id=' . $id, __('Write Article'), 'file-plus');
        if (! $first) {
            $actions[] = $this->action('post', $baseUrl . '/order', __('Up'), 'chevron-up', fields: ['direction' => 'up']);
        }
        if (! $last) {
            $actions[] = $this->action('post', $baseUrl . '/order', __('Down'), 'chevron-down', fields: ['direction' => 'down']);
        }
        $actions[] = $this->action('get', $tree->url($id), d__('admin', 'Open on the site'), 'external-link');
        $actions[] = $this->action('get', $baseUrl . '/delete', __('Delete'), 'trash-2', danger: true, dialog: true);

        return [
            'id'             => $id,
            'title'          => $section['name'],
            'description'    => $section['description'],
            'depth'          => $depth,
            'holds_sections' => $section['dir'],
            'open_to_write'  => ! $section['dir'] && $section['user_add'],
            // With the articles waiting for a moderator: the staff see everything there is.
            'articles'       => $tree->articlesWithin($id, true),
            // The name of a section opens its articles: that is what is looked for in it most.
            'url'            => ArticleListControls::PATH . '?section=' . $id,
            'actions'        => $actions,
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
