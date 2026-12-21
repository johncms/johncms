<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Admin\Application\Services\ListFilterControl;
use Johncms\Modules\Admin\Domain\Enums\SortDirection;
use Johncms\Modules\Downloads\Application\DTO\FileListFilter;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListSort;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;

/**
 * The filter of the list of the files in the panel and its order: read from the query string, and
 * turned into the links of its dropdowns, chips and sortable columns, so that the list works the
 * same without its script.
 */
final readonly class FileListControlsMapper
{
    /** The list of the files: the screen the downloads open on in the panel. */
    public const string PATH = '/admin/downloads';

    /** Where the page of one file lives, by its id. */
    public const string FILE_PATH = '/admin/downloads/files';

    /** The form of a new file; ?section= opens it on that section. */
    public const string NEW_FILE_PATH = self::FILE_PATH . '/new';

    /** The queue of the moderators: the list narrowed to the files waiting for one. */
    public const string AWAITING_URL = self::PATH . '?status=awaiting';

    public function __construct(
        private CategoryTreeRowMapper $tree,
        private ListFilterControl $control,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    public function fromQuery(array $query): FileListFilter
    {
        $search = is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 100) : '';
        $section = is_string($query['section'] ?? null) && ctype_digit($query['section']) ? (int) $query['section'] : 0;
        $status = is_string($query['status'] ?? null) ? DownloadFileListStatus::tryFrom($query['status']) : null;
        $sort = (is_string($query['sort'] ?? null) ? DownloadFileListSort::tryFrom($query['sort']) : null) ?? DownloadFileListSort::DATE;
        $direction = is_string($query['dir'] ?? null) ? SortDirection::tryFrom($query['dir']) : null;
        $author = is_string($query['author'] ?? null) && ctype_digit($query['author']) ? (int) $query['author'] : 0;

        return new FileListFilter(
            search: $search,
            sectionId: $section,
            status: $status ?? DownloadFileListStatus::ANY,
            authorId: $author,
            sort: $sort,
            direction: $direction ?? $sort->defaultDirection(),
        );
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(FileListFilter $filter): array
    {
        return array_filter([
            'q'       => $filter->search,
            'section' => $filter->sectionId > 0 ? (string) $filter->sectionId : '',
            'status'  => $filter->status->value,
            'author'  => $filter->authorId > 0 ? (string) $filter->authorId : '',
            // The order the list takes when nothing is asked stays out of the address.
            'sort'    => $filter->hasDefaultOrder() ? '' : $filter->sort->value,
            'dir'     => $filter->hasDefaultOrder() ? '' : $filter->direction->value,
        ], static fn (string $value): bool => $value !== '');
    }

    public function url(FileListFilter $filter): string
    {
        $query = http_build_query($this->toQuery($filter));

        return self::PATH . ($query === '' ? '' : '?' . $query);
    }

    /**
     * Where an action taken from the list leads back: the list as it was, or the fallback for
     * anything else, so a posted address never sends the moderator off the panel.
     */
    public function returnUrl(string $back, string $fallback): string
    {
        return $back === self::PATH || str_starts_with($back, self::PATH . '?') ? $back : $fallback;
    }

    /**
     * Every section by its id, named by its whole path ("Music / Rock").
     *
     * @param Collection<int, DownloadCategory> $categories Every category, in the order of sort.
     * @return array<int, string>
     */
    public function sectionPaths(Collection $categories): array
    {
        return array_column($this->sections($categories), 'title', 'id');
    }

    /**
     * @param Collection<int, DownloadCategory> $categories Every category, in the order of sort.
     * @param string                            $authorName Who the list is narrowed to; empty for anybody.
     * @return array<string, mixed>
     */
    public function map(FileListFilter $filter, Collection $categories, string $authorName = ''): array
    {
        $sections = $this->sections($categories);
        $filters = [
            $this->sectionFilter($filter, $sections),
            $this->statusFilter($filter),
        ];

        $chips = [];
        if ($filter->search !== '') {
            $chips[] = ['label' => __('Search'), 'value' => $filter->search, 'url' => $this->url($filter->withSearch(''))];
        }
        foreach ($filters as $control) {
            if ($control['chip'] !== null) {
                $chips[] = $control['chip'];
            }
        }
        // The author has no dropdown: the list is narrowed to one by the name in a row.
        if ($filter->authorId > 0) {
            $chips[] = ['label' => __('Author'), 'value' => $authorName, 'url' => $this->url($filter->withAuthor(0))];
        }

        return [
            'action'    => self::PATH,
            'filters'   => $filters,
            'chips'     => $chips,
            // Resetting the filters keeps the order the list is seen in.
            'clear_url' => $chips === [] ? '' : $this->url(new FileListFilter(sort: $filter->sort, direction: $filter->direction)),
            // The search field submits these along with what is typed, so the rest of the filter
            // stays as it is; the field itself carries the search.
            'state'     => $this->toQuery($filter->withSearch('')),
            'section'   => $this->section($filter, $sections),
            'sort'      => $this->sortLinks($filter),
        ];
    }

    /**
     * A sortable column links to the list ordered by it; the column the list is ordered by links
     * to the reverse order.
     *
     * @return array<string, array{url: string, active: bool, direction: string}>
     */
    private function sortLinks(FileListFilter $filter): array
    {
        $links = [];

        foreach (DownloadFileListSort::cases() as $sort) {
            $active = $filter->sort === $sort;
            $direction = $active ? $filter->direction->reverse() : $sort->defaultDirection();

            $links[$sort->value] = [
                'url'       => $this->url($filter->withSort($sort, $direction)),
                'active'    => $active,
                'direction' => $active ? $filter->direction->value : '',
            ];
        }

        return $links;
    }

    /**
     * @param Collection<int, DownloadCategory> $categories
     * @return list<array{id: int, title: string}>
     */
    private function sections(Collection $categories): array
    {
        // The first option of the tree is its top level, which is no section of its own.
        return array_slice($this->tree->parentOptions($categories), 1);
    }

    /**
     * The section the list is narrowed to, by its whole path, with what can be done to it from here.
     *
     * @param list<array{id: int, title: string}> $sections
     * @return array{title: string, edit_url: string}|null
     */
    private function section(FileListFilter $filter, array $sections): ?array
    {
        foreach ($sections as $section) {
            if ($section['id'] === $filter->sectionId) {
                return [
                    'title'    => $section['title'],
                    'edit_url' => '/admin/downloads/categories/' . $section['id'] . '/edit',
                ];
            }
        }

        return null;
    }

    /**
     * @param list<array{id: int, title: string}> $sections Every section, by its path.
     * @return array<string, mixed>
     */
    private function sectionFilter(FileListFilter $filter, array $sections): array
    {
        $options = [['title' => __('Any'), 'url' => $this->url($filter->withSection(0)), 'active' => $filter->sectionId === 0]];

        foreach ($sections as $section) {
            $options[] = [
                'title'  => $section['title'],
                'url'    => $this->url($filter->withSection($section['id'])),
                'active' => $filter->sectionId === $section['id'],
            ];
        }

        $control = $this->control->build('section', __('Section'), $options, $this->url($filter->withSection(0)));
        $control['searchable'] = true;

        return $control;
    }

    /**
     * @return array<string, mixed>
     */
    private function statusFilter(FileListFilter $filter): array
    {
        $titles = [
            DownloadFileListStatus::ANY->value       => __('Any'),
            DownloadFileListStatus::PUBLISHED->value => __('Published'),
            DownloadFileListStatus::AWAITING->value  => __('Waiting for moderation'),
            DownloadFileListStatus::HIDDEN->value    => __('Hidden'),
        ];

        $options = [];
        foreach ($titles as $value => $title) {
            $status = DownloadFileListStatus::from($value);
            $options[] = ['title' => $title, 'url' => $this->url($filter->withStatus($status)), 'active' => $filter->status === $status];
        }

        return $this->control->build('status', __('Status'), $options, $this->url($filter->withStatus(DownloadFileListStatus::ANY)));
    }
}
