<?php

declare(strict_types=1);

namespace Tests\Unit\Content;

use Johncms\Content\Html\HtmlFragment;
use Johncms\Content\RenderedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RenderedTextTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function messages(): iterable
    {
        yield 'paragraphs' => ['<p>First  <b>line</b>.</p><p>Second.<br>Third.</p>', "First line.\nSecond.\nThird."];
        yield 'code and a link' => ['<p>Call <code>exit()</code>, see <a href="https://a.test">https://a.test</a></p><pre><code>if (a &lt; b)</code></pre>', "Call exit(), see https://a.test\nif (a < b)"];
        yield 'a quote' => ['<blockquote><p>Said</p></blockquote><p>I agree.</p>', 'I agree.'];
        yield 'a table' => ['<table><tr><td>a</td><td>b</td></tr><tr><td>c</td></tr></table>', "a b\nc"];
        yield 'a player only' => ['<div class="ratio"><iframe src="https://a.test"></iframe></div>', ''];
        yield 'nothing' => [' ', ''];
    }

    #[DataProvider('messages')]
    public function testTheWholeTextIsKept(string $rendered, string $expected): void
    {
        self::assertSame($expected, (new RenderedText(new HtmlFragment()))->of($rendered));
    }
}
