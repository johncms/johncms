<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Modules\Admin\Application\Services\ListFilterControl;
use Johncms\Modules\Downloads\Application\DTO\FileListFilter;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileListStatus;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;

/**
 * The filter of the list of the files in the panel: read from the query string, and turned into
 * the links of its dropdowns and chips, so that the list works the same without its script.
 */
final readonly class FileListControlsMapper
{
    public const string PATH = '/admin/downloads/files';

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

        return new FileListFilter(search: $search, sectionId: $section, status: $status ?? DownloadFileListStatus::ANY);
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
        ], static fn (string $value): bool => $value !== '');
    }

    public function url(FileListFilter $filter): string
    {
        $query = http_build_query($this->toQuery($filter));

        return self::PATH . ($query === '' ? '' : '?' . $query);
    }

    /**
     * @param Collection<int, DownloadCategory> $categories Every category, in the order of sort.
     * @return array<string, mixed>
     */
    public function map(FileListFilter $filter, Collection $categories): array
    {
        $filters = [
            $this->sectionFilter($filter, $categories),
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

        return [
            'action'    => self::PATH,
            'filters'   => $filters,
            'chips'     => $chips,
            'clear_url' => $chips === [] ? '' : self::PATH,
            // The search field submits these along with what is typed, so the rest of the filter
            // stays as it is; the field itself carries the search.
            'state'     => $this->toQuery($filter->withSearch('')),
        ];
    }

    /**
     * @param Collection<int, DownloadCategory> $categories
     * @return array<string, mixed>
     */
    private function sectionFilter(FileListFilter $filter, Collection $categories): array
    {
        $options = [['title' => __('Any'), 'url' => $this->url($filter->withSection(0)), 'active' => $filter->sectionId === 0]];

        // The first option of the tree is its top level, which is no section of its own.
        foreach (array_slice($this->tree->parentOptions($categories), 1) as $section) {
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
        ];

        $options = [];
        foreach ($titles as $value => $title) {
            $status = DownloadFileListStatus::from($value);
            $options[] = ['title' => $title, 'url' => $this->url($filter->withStatus($status)), 'active' => $filter->status === $status];
        }

        return $this->control->build('status', __('Status'), $options, $this->url($filter->withStatus(DownloadFileListStatus::ANY)));
    }
}
