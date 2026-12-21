<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Articles;

use Johncms\Modules\Admin\Application\Services\ListFilterControl;
use Johncms\Modules\Library\Application\DTO\ArticleListFilter;
use Johncms\Modules\Library\Application\Sections\LibrarySectionRows;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTree;
use Johncms\Modules\Library\Domain\Enums\ArticleListStatus;

/**
 * The filter of the list of the articles in the panel: read from the query string, and turned into
 * the links of its dropdowns and chips, so that the list works the same without its script.
 */
final readonly class ArticleListControls
{
    /** The library opens on the list of its articles in the panel. */
    public const string PATH = '/admin/library';

    /** Where the forms and the actions of an article live. */
    public const string ARTICLES_PATH = self::PATH . '/articles';

    /** The queue of the moderators: the list narrowed to the articles waiting for one. */
    public const string AWAITING_URL = self::PATH . '?status=awaiting';

    public function __construct(
        private ListFilterControl $control,
    ) {
    }

    /**
     * The form of a new article.
     *
     * @param int    $sectionId The section chosen in it beforehand, 0 for none.
     * @param string $back      The list as it is, where saving leads back; empty for the list of the section.
     */
    public static function newUrl(int $sectionId = 0, string $back = ''): string
    {
        return self::withQuery(self::ARTICLES_PATH . '/new', ['section' => $sectionId > 0 ? (string) $sectionId : '', 'back' => $back]);
    }

    /** The form of an article; saving leads back to the list as it is, the whole one by default. */
    public static function editUrl(int $id, string $back = ''): string
    {
        return self::withQuery(self::ARTICLES_PATH . '/' . $id . '/edit', ['back' => $back === self::PATH ? '' : $back]);
    }

    /** @param array<string, mixed> $query */
    public function fromQuery(array $query): ArticleListFilter
    {
        $status = is_string($query['status'] ?? null) ? ArticleListStatus::tryFrom($query['status']) : null;

        return new ArticleListFilter(
            search: is_string($query['q'] ?? null) ? mb_substr(trim($query['q']), 0, 100) : '',
            sectionId: is_string($query['section'] ?? null) && ctype_digit($query['section']) ? (int) $query['section'] : 0,
            status: $status ?? ArticleListStatus::ANY,
        );
    }

    /** @return array<string, string> */
    public function toQuery(ArticleListFilter $filter): array
    {
        return array_filter([
            'q'       => $filter->search,
            'section' => $filter->sectionId > 0 ? (string) $filter->sectionId : '',
            'status'  => $filter->status->value,
        ], static fn (string $value): bool => $value !== '');
    }

    public function url(ArticleListFilter $filter): string
    {
        return self::withQuery(self::PATH, $this->toQuery($filter));
    }

    /** @param array<string, string> $query The empty ones are left out. */
    private static function withQuery(string $path, array $query): string
    {
        $query = http_build_query(array_filter($query, static fn (string $value): bool => $value !== ''));

        return $query === '' ? $path : $path . '?' . $query;
    }

    /**
     * Where an action taken from the list leads back: the list as it was, or the fallback for
     * anything else, so a posted address never sends the moderator off the panel.
     */
    public function returnUrl(string $back, string $fallback = self::PATH): string
    {
        return $back === self::PATH || str_starts_with($back, self::PATH . '?') ? $back : $fallback;
    }

    /** @return array<string, mixed> */
    public function map(ArticleListFilter $filter, LibrarySectionTree $tree): array
    {
        $filters = [$this->sectionFilter($filter, $tree), $this->statusFilter($filter)];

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
            'section'   => $this->section($filter, $tree),
        ];
    }

    /**
     * The section the list is narrowed to, by its whole path, with what can be done to it from here.
     *
     * @return array{title: string, edit_url: string, write_url: string}|null
     */
    private function section(ArticleListFilter $filter, LibrarySectionTree $tree): ?array
    {
        $id = $filter->sectionId;
        $section = $tree->get($id);
        if ($section === null) {
            return null;
        }

        return [
            'title'     => $tree->pathName($id),
            'edit_url'  => LibrarySectionRows::BASE_URL . '/' . $id . '/edit',
            // Articles are written only into a section that holds them.
            'write_url' => $section['dir'] ? '' : self::newUrl($id, $this->url($filter)),
        ];
    }

    /** @return array<string, mixed> */
    private function sectionFilter(ArticleListFilter $filter, LibrarySectionTree $tree): array
    {
        $anyUrl = $this->url($filter->withSection(0));
        $options = [];
        foreach ($tree->all() as $section) {
            $options[] = [
                'title'  => $tree->pathName($section['id']),
                'url'    => $this->url($filter->withSection($section['id'])),
                'active' => $filter->sectionId === $section['id'],
            ];
        }
        usort($options, static fn (array $a, array $b): int => strnatcasecmp($a['title'], $b['title']));

        $any = ['title' => __('Any'), 'url' => $anyUrl, 'active' => $filter->sectionId === 0];

        return $this->control->build('section', __('Section'), [$any, ...$options], $anyUrl) + ['searchable' => true];
    }

    /** @return array<string, mixed> */
    private function statusFilter(ArticleListFilter $filter): array
    {
        $options = [];
        foreach (ArticleListStatus::cases() as $status) {
            $options[] = [
                'title'  => match ($status) {
                    ArticleListStatus::ANY       => __('Any'),
                    ArticleListStatus::PUBLISHED => __('Published'),
                    ArticleListStatus::AWAITING  => __('Waiting for moderation'),
                },
                'url'    => $this->url($filter->withStatus($status)),
                'active' => $filter->status === $status,
            ];
        }

        return $this->control->build('status', __('Status'), $options, $this->url($filter->withStatus(ArticleListStatus::ANY)));
    }
}
