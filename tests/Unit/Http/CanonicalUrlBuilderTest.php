<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Johncms\Config\ConfigRepository;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\QueryStringBuilder;
use Johncms\Http\Request;
use Johncms\Http\SiteBaseUrl;
use PHPUnit\Framework\TestCase;

final class CanonicalUrlBuilderTest extends TestCase
{
    private CanonicalUrlBuilder $builder;

    protected function setUp(): void
    {
        ConfigRepository::init(['johncms' => ['homeurl' => 'https://example.com/']]);
        $this->builder = new CanonicalUrlBuilder(new SiteBaseUrl(), new QueryStringBuilder());
    }

    public function testBuildUsesTheAbsoluteSiteAddressAndExplicitFilters(): void
    {
        $request = Request::create('http://internal/community/search?utm_source=newsletter');

        self::assertSame(
            'https://example.com/community/search/?search=Ada+Lovelace&sort=recent',
            $this->builder->build(
                $request,
                '/community/search/',
                ['search' => 'Ada Lovelace', 'sort' => 'recent'],
            ),
        );
    }

    public function testAnAddressOfAFileBecomesAbsoluteWhateverItIs(): void
    {
        $request = Request::create('http://internal/library/');

        self::assertSame('https://example.com/upload/cover.png', $this->builder->absolute($request, '/upload/cover.png'));
        self::assertSame('https://cdn.example.com/cover.png', $this->builder->absolute($request, 'https://cdn.example.com/cover.png'));
        self::assertSame('https://cdn.example.com/cover.png', $this->builder->absolute($request, '//cdn.example.com/cover.png'));
        self::assertSame('', $this->builder->absolute($request, ''));
    }

    public function testFirstPageOmitsPageAndDoesNotCopyRequestQueryParameters(): void
    {
        $request = Request::create('https://example.com/help/avatars/animals/?page=8&utm_source=newsletter');

        self::assertSame(
            'https://example.com/help/avatars/animals/',
            $this->builder->buildPaginated(
                $request,
                '/help/avatars/animals/',
                1,
                ['page' => 8],
            ),
        );
    }

    public function testLaterPageKeepsFiltersAndUsesTheCurrentPage(): void
    {
        $request = Request::create('https://example.com/community/search?page=3');

        self::assertSame(
            'https://example.com/community/search/?search=Ada+Lovelace&page=3',
            $this->builder->buildPaginated(
                $request,
                '/community/search/',
                3,
                ['search' => 'Ada Lovelace', 'page' => 2],
            ),
        );
    }

    public function testLaterPageUsesTheGivenPageParameterAfterTheFilters(): void
    {
        $request = Request::create('https://example.com/library/fiction/story-7/?part=2&comments_page=4&page=9');

        self::assertSame(
            'https://example.com/library/fiction/story-7/?part=2&comments_page=4',
            $this->builder->buildPaginated(
                request:     $request,
                path:        '/library/fiction/story-7/',
                page:        4,
                queryParams: ['part' => 2, 'comments_page' => 9],
                pageParam:   'comments_page',
            ),
        );
    }
}
