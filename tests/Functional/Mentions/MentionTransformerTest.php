<?php

declare(strict_types=1);

namespace Tests\Functional\Mentions;

use Johncms\Auth\CurrentUser;
use Johncms\Content\ContentContext;
use Johncms\Content\Html\HtmlFragment;
use Johncms\Mentions\MentionTransformer;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class MentionTransformerTest extends FunctionalTestCase
{
    public function testAMemberSeesALinkToTheLoginAsWritten(): void
    {
        $this->signIn();

        self::assertSame(
            '<p>Hi <a class="site-mention" href="/profile/@admin">@Admin</a>, look.</p>',
            $this->transform('<p>Hi @Admin, look.</p>'),
        );
    }

    /** Search engines are guests: they get the mention marked, with nothing to follow. */
    public function testAGuestSeesTheMentionWithoutALink(): void
    {
        $this->handleRequest('/');
        self::assertTrue($this->container()->get(CurrentUser::class)->isGuest());

        self::assertSame(
            '<p>Hi <span class="site-mention">@Admin</span>, look.</p>',
            $this->transform('<p>Hi @Admin, look.</p>'),
        );
    }

    public function testSeveralMentionsInOneTextNode(): void
    {
        $this->signIn();

        self::assertSame(
            '<p><a class="site-mention" href="/profile/@one">@one</a> &amp; <a class="site-mention" href="/profile/@two">@two</a></p>',
            $this->transform('<p>@one &amp; @two</p>'),
        );
    }

    public function testLinksCodeAndAddressesStayAsTheyWere(): void
    {
        $this->signIn();
        $html = '<p><a href="/x">@linked</a> user@mail.ru</p><pre><code>@coded</code></pre>';

        self::assertSame($html, $this->transform($html));
    }

    /** A mention in a quote is shown too; it only tells nobody. */
    public function testAQuotedMentionIsStillShown(): void
    {
        $this->signIn();

        self::assertStringContainsString('href="/profile/@quoted"', $this->transform('<blockquote><p>@quoted</p></blockquote>'));
    }

    private function transform(string $html): string
    {
        $fragment = new HtmlFragment();
        $document = $fragment->parse($html);
        $this->container()->get(MentionTransformer::class)->transform($document, new ContentContext());

        return $fragment->serialize($document);
    }

    private function signIn(): void
    {
        $user = FunctionalUserFactory::create();
        $this->handleRequest('/', cookies: $this->actingAs($user));
        self::assertSame($user->id, $this->container()->get(CurrentUser::class)->id());
    }
}
