<?php

declare(strict_types=1);

namespace Tests\Unit\Mentions;

use Johncms\Content\Html\HtmlFragment;
use Johncms\Mentions\MentionParser;
use PHPUnit\Framework\TestCase;

final class MentionParserTest extends TestCase
{
    private MentionParser $parser;

    protected function setUp(): void
    {
        $this->parser = new MentionParser(new HtmlFragment());
    }

    public function testLoginsAreFoundOnceAndLowercased(): void
    {
        self::assertSame(['vasia_pupkin', 'admin'], $this->parser->logins('<p>@Vasia_Pupkin, @admin и снова @admin!</p>'));
    }

    public function testATextWithoutTheSignCostsNoParse(): void
    {
        self::assertSame([], $this->parser->logins('<p>nobody here</p>'));
    }

    public function testAnAddressIsNotAMention(): void
    {
        self::assertSame([], $this->parser->logins('<p>write to user@mail.ru or почта@site.ru</p>'));
    }

    public function testOneLetterIsNotALogin(): void
    {
        self::assertSame([], $this->parser->logins('<p>@a b</p>'));
    }

    /** Quoting a post must not call the people it mentioned once more. */
    public function testQuotesLinksAndCodeAreSkipped(): void
    {
        $html = '<blockquote><p>@quoted</p></blockquote>'
            . '<p><a href="/x">@linked</a></p>'
            . '<pre><code>@coded</code></pre>'
            . '<p>@kept</p>';

        self::assertSame(['kept'], $this->parser->logins($html));
    }
}
