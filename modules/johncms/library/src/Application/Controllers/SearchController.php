<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\Utils;
use Johncms\Modules\Library\Application\View\LibraryArticleCards;
use Johncms\Modules\Library\Application\View\LibraryToolbar;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\NavChain;
use Johncms\Utils\PlainTextFormatter;
use Twig\Markup;

final readonly class SearchController
{
    private const int MIN_LENGTH = 4;
    private const int MAX_LENGTH = 64;

    public function __construct(
        private NavChain $navChain,
        private LibraryTextRepositoryInterface $repository,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private LibrarySectionTreeReader $sectionTree,
        private LibraryArticleCards $articleCards,
        private LibraryToolbar $toolbar,
        private SiteBaseUrl $siteBaseUrl,
        private QueryStringBuilder $queryStringBuilder,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->navChain->add(__('Library'), '/library/');
        $this->navChain->add(__('Search'));

        // The operators of the boolean mode of MySQL are taken out: the words are searched as they are.
        $query = trim((string) preg_replace('/[+\-><()~*"]+/', ' ', rawurldecode(trim($request->queryParam('search', '')))));
        $inTitle = $request->query->has('t');
        $length = mb_strlen($query);
        $error = $query !== '' && ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH)
            ? __('The query takes from %d to %d characters.', self::MIN_LENGTH, self::MAX_LENGTH)
            : '';
        $searched = $query !== '' && $error === '';

        $canonicalQuery = [];
        if ($searched) {
            $canonicalQuery['search'] = $query;
            if ($inTitle) {
                $canonicalQuery['t'] = 1;
            }
        }

        $total = $searched ? $this->repository->searchCount($query, $inTitle) : 0;
        $pagination = $this->paginationFactory->create($total);
        $redirectUrl = $this->paginationGuard->redirectUrl($pagination);
        if ($redirectUrl !== null) {
            redirect($redirectUrl);
        }
        if ($searched && $pagination->getCurrentPage() > 1) {
            $canonicalQuery['page'] = $pagination->getCurrentPage();
        }
        $canonical = $this->siteBaseUrl->resolve($request);
        $canonical .= $this->queryStringBuilder->build(
            path:        '/library/search',
            queryParams: [],
            addParams:   $canonicalQuery,
        );

        $pageTitle = $searched ? __('Search results for: %s', $query) : __('Search');
        $meta = new PageMeta($pageTitle . ' — ' . __('Library'), $pagination->getCurrentPage());

        $results = [];
        if ($searched && $total > 0) {
            $texts = $this->repository->search($query, $inTitle, $pagination->getCurrentPage(), $pagination->getPerPage());
            $results = $this->articleCards->present($texts, $this->sectionTree->read());
            foreach ($texts as $index => $text) {
                $results[$index] = $this->highlight($results[$index], (string) $text->getAttribute('text'), $query, $inTitle);
            }
        }

        return new ViewResponse('@library/public/search.twig', [
            'title'       => $meta->title,
            'page_title'  => $pageTitle,
            'description' => $meta->description,
            'canonical'   => $canonical,
            'query'       => $query,
            'in_titles'   => $inTitle,
            'searched'    => $searched,
            'error'       => $error,
            'total'       => $total,
            'results'     => $results,
            'toolbar'     => $this->toolbar->data('search'),
            'pagination'  => $pagination->hasPages() ? $pagination->render() : null,
        ]);
    }

    /**
     * Marks the words found: in the title when the search was in the titles, otherwise in an excerpt
     * of the text around the first of them, which takes the place of the announcement. Both are
     * escaped here and become markup.
     *
     * @param array<string, mixed> $card
     * @return array<string, mixed>
     */
    private function highlight(array $card, string $html, string $query, bool $inTitle): array
    {
        $words = explode(' ', $query);
        $name = PlainTextFormatter::escape((string) $card['name']);

        if ($inTitle) {
            foreach ($words as $word) {
                $name = Utils::replaceKeywords($word, $name);
            }

            return ['name' => new Markup($name, 'UTF-8')] + $card;
        }

        $plainText = trim((string) preg_replace('/\s+/u', ' ', strip_tags($html)));
        $position = 0;
        foreach ($words as $word) {
            $found = mb_stripos($plainText, $word);
            if ($found !== false) {
                $position = max(0, $found - 100);
                break;
            }
        }
        $excerpt = PlainTextFormatter::escape(($position > 0 ? '…' : '') . mb_substr($plainText, $position, 300) . '…');
        foreach ($words as $word) {
            $excerpt = Utils::replaceKeywords($word, $excerpt);
        }

        return ['announce' => new Markup($excerpt, 'UTF-8')] + $card;
    }
}
