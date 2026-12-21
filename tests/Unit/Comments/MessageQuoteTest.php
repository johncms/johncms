<?php

declare(strict_types=1);

namespace Tests\Unit\Comments;

use Johncms\Comments\Application\MessageQuote;
use Johncms\Comments\Application\QuoteKind;
use Johncms\Content\Html\HtmlFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageQuoteTest extends TestCase
{
    private const string URL = '/forum/post/12/';

    #[DataProvider('answers')]
    public function testTheQuoteIsKnownByItsLink(string $html, QuoteKind $expected): void
    {
        self::assertSame($expected, $this->quote()->kindIn($html, self::URL));
    }

    /** @return iterable<string, array{string, QuoteKind}> */
    public static function answers(): iterable
    {
        yield 'no quote' => ['<p>Yes</p>', QuoteKind::None];
        yield 'a link outside of a quote alone' => ['<p><a href="/forum/post/12/">here</a></p>', QuoteKind::None];
        yield 'the message quoted' => ['<blockquote><p><a href="/forum/post/12/">A</a>:</p></blockquote><p>Yes</p>', QuoteKind::Linked];
        yield 'the second of two quotes' => ['<blockquote><p>Other</p></blockquote><blockquote><p><a href="/forum/post/12/">A</a></p></blockquote>', QuoteKind::Linked];
        yield 'a quote without a link' => ['<blockquote><p>A, today: words</p></blockquote>', QuoteKind::Unlinked];
        yield 'a quote, and the link beside it' => ['<blockquote><p>Words</p></blockquote><p><a href="/forum/post/12/">here</a></p>', QuoteKind::Unlinked];
        yield 'another message quoted' => ['<blockquote><p><a href="/forum/post/123/">B</a></p></blockquote>', QuoteKind::Unlinked];
    }

    public function testTheQuoteNamesTheAuthorAndHoldsTheirOwnWordsAlone(): void
    {
        $quote = $this->quote()->of('Tom & <b>', self::URL, '<blockquote><p>Other</p></blockquote><p>My <b>words</b></p>');

        self::assertSame('<blockquote><p><a href="/forum/post/12/">Tom &amp; &lt;b&gt;</a>:</p><p>My <b>words</b></p></blockquote><p></p>', $quote);
        self::assertSame(QuoteKind::Linked, $this->quote()->kindIn($quote, self::URL));
    }

    private function quote(): MessageQuote
    {
        return new MessageQuote(new HtmlFragment());
    }
}
