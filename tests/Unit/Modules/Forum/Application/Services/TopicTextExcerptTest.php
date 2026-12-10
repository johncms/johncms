<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Forum\Application\Services;

use Johncms\Config\ConfigRepository;
use Johncms\Content\Html\HtmlFragment;
use Johncms\Modules\Forum\Application\Services\TopicTextExcerpt;
use Johncms\Security\HtmlPurifierFactory;
use Johncms\Security\HtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The description of a topic is the start of its first post in words: code, quotes, video and
 * links are not what a search snippet should show, in the posts of the editor and in the plain
 * text with BBCode of the old versions alike.
 */
final class TopicTextExcerptTest extends TestCase
{
    protected function setUp(): void
    {
        ConfigRepository::init(require CONFIG_PATH . 'autoload' . DS . 'htmlpurifier.global.php');
    }

    protected function tearDown(): void
    {
        ConfigRepository::init([]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function posts(): iterable
    {
        yield 'paragraphs of the editor' => ['<p>First line.</p><p>Second <strong>line</strong>.</p>', 'First line. Second line.'];
        yield 'old plain text' => ["How to install?<br />\nI tried twice.", 'How to install? I tried twice.'];
        yield 'a code block' => ['<p>My form:</p><pre><code class="language-php">&lt;?php echo 1;</code></pre><p>Why?</p>', 'My form: Why?'];
        yield 'inline code' => ['<p>Call <code>exit()</code> here.</p>', 'Call here.'];
        yield 'a quote' => ['<blockquote><p>Somebody said</p></blockquote><p>I agree.</p>', 'I agree.'];
        yield 'an embedded video' => ['<p>Look:</p><oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed>', 'Look:'];
        yield 'a player of the old versions' => ['Look:<br /><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>', 'Look:'];
        yield 'a link written as text' => ['Watch https://youtu.be/dQw4w9WgXcQ and www.example.com today', 'Watch and today'];
        yield 'code of the old BBCode' => ['Here: [php]<?php echo 1; ?>[/php] does not work', 'Here: does not work'];
        yield 'a player of the old BBCode' => ['[youtube]dQw4w9WgXcQ[/youtube] my video', 'my video'];
        yield 'formatting of the old BBCode' => ['[b]Bold[/b] and [url=https://example.com]a link[/url]', 'Bold and a link'];
        yield 'the note of a merged post' => ['Question<br /><small class="gray">Added: 27.03.2024</small><br />More', 'Question More'];
    }

    #[DataProvider('posts')]
    public function testOnlyTheWordsOfTheAuthorAreKept(string $post, string $expected): void
    {
        self::assertSame($expected, $this->excerpt()->of($post));
    }

    public function testAPostOfNothingButCodeAndVideoGivesNothing(): void
    {
        self::assertSame('', $this->excerpt()->of('<pre><code>x = 1</code></pre><oembed url="https://youtu.be/dQw4w9WgXcQ"></oembed>'));
        self::assertSame('', $this->excerpt()->of('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        self::assertSame('', $this->excerpt()->of(''));
    }

    public function testALongPostIsCutAtAWord(): void
    {
        $excerpt = $this->excerpt()->of('<p>' . str_repeat('word ', 60) . '</p>', 30);

        self::assertSame('word word word word word word…', $excerpt);
        self::assertLessThanOrEqual(30, mb_strlen($excerpt));
        self::assertSame('alpha bravo…', $this->excerpt()->of('alpha bravo charlie delta', 15), 'Half a word is dropped.');
    }

    private function excerpt(): TopicTextExcerpt
    {
        return new TopicTextExcerpt(
            sanitizer: new HtmlSanitizer(new HtmlPurifierFactory()),
            fragment: new HtmlFragment(),
        );
    }
}
