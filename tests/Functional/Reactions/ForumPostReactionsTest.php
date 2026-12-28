<?php

declare(strict_types=1);

namespace Tests\Functional\Reactions;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Config\ConfigRepository;
use Johncms\Modules\Forum\Application\Reactions\ForumPostReactionSubject;
use Johncms\Modules\Forum\Application\Services\ForumTopicStatsRecalculator;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Reactions\Domain\Reaction;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

/**
 * The reactions under the posts of the forum: one per member and post, put, replaced and taken
 * back by the same address; only the smilies of the set, a limited number of kinds per post, and
 * none on a closed topic or by a member banned from the forum.
 */
final class ForumPostReactionsTest extends FunctionalTestCase
{
    /** Smilies of SmileyFixture::standard(). */
    private const array SET = [':D', ':P', ':)', ':('];

    private int $topic;
    private int $author;

    /** @var array<string, mixed> The settings of the reactions the test runs with. */
    private array $reactions = [
        'enabled'       => true,
        'allowed'       => self::SET,
        'max_kinds'     => 8,
        'visible_chips' => 6,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        SmileyFixture::standard($this->container());

        $this->author = FunctionalUserFactory::create(['name' => 'Author'])->id;
        $section = Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'description' => '', 'section_type' => 1]);
        $this->topic = Fixture::insert('forum_topic', [
            'section_id' => $section,
            'name'       => 'A topic',
            'slug'       => 'a-topic',
            'user_id'    => $this->author,
            'user_name'  => 'Author',
            'deleted'    => 0,
            'closed'     => 0,
            'pinned'     => 0,
        ]);
    }

    public function testAMemberPutsAReactionAndGetsTheReactionsDrawnAnew(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();

        $response = $this->react($post, ':D', $member);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $html = (string) $response->getContent();
        self::assertStringContainsString('data-reactions-url="/reactions/forum_post/' . $post . '"', $html);
        self::assertMatchesRegularExpression('/site-reactions__chip--mine"\s+data-reaction=":D"/', $html);
        self::assertSame([':D'], $this->codes($post));
    }

    public function testTheSameReactionAgainTakesItBackAndAnotherReplacesIt(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();

        $this->react($post, ':D', $member);
        $this->react($post, ':P', $member);
        self::assertSame([':P'], $this->codes($post), 'One reaction per member: the second replaces the first.');

        $this->react($post, ':P', $member);
        self::assertSame([], $this->codes($post));
    }

    public function testAGuestCannotReact(): void
    {
        $post = $this->post();

        $response = $this->withSet(fn (): Response => $this->handleRequest(
            '/reactions/forum_post/' . $post,
            'POST',
            $this->withCsrfToken(['reaction' => ':D']),
        ));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame(d__('system', 'Sign in to react.'), json_decode((string) $response->getContent(), true)['message']);
        self::assertSame([], $this->codes($post));
    }

    public function testAClosedTopicTakesNoReactions(): void
    {
        $post = $this->post();
        Capsule::table('forum_topic')->where('id', $this->topic)->update(['closed' => 1]);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->react($post, ':D', FunctionalUserFactory::create())->getStatusCode());
    }

    public function testAMemberBannedFromTheForumCannotReact(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();
        Fixture::insert('cms_ban_users', ['user_id' => $member->id, 'ban_type' => 11, 'ban_time' => time() + 3600]);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->react($post, ':D', $member)->getStatusCode());
    }

    public function testOnlyTheSmiliesOfTheSetArePut(): void
    {
        $post = $this->post();

        $response = $this->react($post, ':not-a-reaction:', FunctionalUserFactory::create());

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame([], $this->codes($post));
    }

    public function testAFullPostTakesOnlyTheKindsItHolds(): void
    {
        $post = $this->post();

        $this->withSet(function () use ($post): void {
            $this->react($post, ':D', FunctionalUserFactory::create());
            $this->react($post, ':P', FunctionalUserFactory::create());

            $late = FunctionalUserFactory::create();
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->react($post, ':)', $late)->getStatusCode());
            self::assertSame(Response::HTTP_OK, $this->react($post, ':D', $late)->getStatusCode(), 'A kind the post holds may be joined.');
        }, ['max_kinds' => 2]);

        self::assertSame([':D', ':D', ':P'], $this->codes($post));
    }

    public function testTheOnlyHolderOfAKindReplacesItOnAFullPost(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();

        $this->withSet(function () use ($post, $member): void {
            $this->react($post, ':D', FunctionalUserFactory::create());
            $this->react($post, ':P', $member);

            self::assertSame(Response::HTTP_OK, $this->react($post, ':)', $member)->getStatusCode(), 'Its kind leaves with it, so the new one fits.');
        }, ['max_kinds' => 2]);

        self::assertSame([':)', ':D'], $this->codes($post));
    }

    public function testTheTopicShowsTheReactionsWithTheirNumbers(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();
        $this->react($post, ':P', FunctionalUserFactory::create());
        $this->react($post, ':P', FunctionalUserFactory::create());
        $this->react($post, ':D', $member);

        $page = $this->withSet(fn (): string => (string) $this->handleRequest('/forum/talk/a-topic-' . $this->topic . '/', cookies: $this->actingAs($member))->getContent());

        self::assertMatchesRegularExpression('/data-reaction=":P".*?data-reaction-count="2".*?data-reaction=":D".*?data-reaction-count="1"/s', $page, 'The most put first.');
        self::assertMatchesRegularExpression('/site-reactions__chip--mine"\s+data-reaction=":D"/', $page);
        self::assertStringContainsString('data-reactions-add', $page);
    }

    public function testAFewReactionsShowTheFacesOfTheMembersAndMoreShowNumbers(): void
    {
        $post = $this->post();
        foreach (range(1, ReactionsService::FACES) as $ignored) {
            $this->react($post, ':P', FunctionalUserFactory::create());
        }

        $page = $this->topicPage();
        self::assertSame(ReactionsService::FACES, substr_count($page, 'site-reactions__face"'));
        self::assertStringNotContainsString('site-reactions__count', $page);

        $this->react($post, ':D', FunctionalUserFactory::create());

        $page = $this->topicPage();
        self::assertStringNotContainsString('site-reactions__face"', $page);
        self::assertMatchesRegularExpression('/site-reactions__count" aria-hidden="true">' . ReactionsService::FACES . '</', $page);
    }

    public function testTheProfileCountsTheReactionsOthersPutOnThePostsOfTheMember(): void
    {
        $post = $this->post();
        $this->react($post, ':P', FunctionalUserFactory::create());
        $this->react($post, ':D', FunctionalUserFactory::create());
        $this->react($post, ':D', User::query()->findOrFail($this->author));

        self::assertSame(2, $this->withSet(fn (): ?int => $this->container()->get(ReactionsService::class)->receivedBy($this->author)), 'A reaction to one\'s own post is not counted.');

        $profile = $this->withSet(fn (): string => (string) $this->handleRequest('/profile/' . $this->author, cookies: $this->actingAs(FunctionalUserFactory::create()))->getContent());
        self::assertMatchesRegularExpression('/<dt>' . preg_quote(dn__('profile', 'reaction received', 'reactions received', 2), '/') . '<\/dt>\s*<dd>2<\/dd>/', $profile);
    }

    public function testSwitchedOffReactionsAreNeitherShownNorTaken(): void
    {
        $post = $this->post();
        $member = FunctionalUserFactory::create();
        $this->react($post, ':D', $member);

        $this->withSet(function () use ($post, $member): void {
            $page = (string) $this->handleRequest('/forum/talk/a-topic-' . $this->topic . '/', cookies: $this->actingAs($member))->getContent();
            self::assertStringNotContainsString('data-reactions-url', $page);
            self::assertSame(Response::HTTP_NOT_FOUND, $this->react($post, ':P', $member)->getStatusCode());
        }, ['enabled' => false]);

        self::assertSame([':D'], $this->codes($post), 'The reactions put before are kept.');
    }

    public function testTheCardListsWhoPutAReaction(): void
    {
        $post = $this->post();
        $this->react($post, ':D', FunctionalUserFactory::create(['name' => 'Alice']));
        $this->react($post, ':P', FunctionalUserFactory::create(['name' => 'Bob']));

        $html = $this->withSet(fn (): string => (string) $this->handleRequest('/reactions/forum_post/' . $post . '/users?reaction=' . rawurlencode(':D'))->getContent());

        self::assertStringContainsString('data-reactors-total="1"', $html);
        self::assertStringContainsString('>Alice<', $html);
        self::assertStringNotContainsString('Bob', $html);
    }

    public function testThePickerIsOfferedTheSetInItsOrder(): void
    {
        $response = $this->withSet(fn (): Response => $this->handleRequest('/reactions'));

        self::assertSame(self::SET, array_column(json_decode((string) $response->getContent(), true)['reactions'], 'code'));
    }

    public function testAPostDeletedForGoodTakesItsReactionsWithIt(): void
    {
        $this->post();
        $post = $this->post();
        $this->react($post, ':D', FunctionalUserFactory::create());

        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1', 'action' => 'delete'], FunctionalUserFactory::createSupervisor());

        self::assertSame([], $this->codes($post));
    }

    public function testAHiddenPostKeepsItsReactionsButTakesNoMore(): void
    {
        $this->post();
        $post = $this->post();
        $member = FunctionalUserFactory::create();
        $this->react($post, ':D', $member);

        $this->postForm('/forum/delete-post/' . $post . '/', ['confirmed' => '1'], FunctionalUserFactory::createSupervisor());

        self::assertSame([':D'], $this->codes($post));
        self::assertSame(Response::HTTP_NOT_FOUND, $this->react($post, ':D', $member)->getStatusCode(), 'The member no longer sees the post.');
    }

    private function react(int $post, string $code, User $member): Response
    {
        return $this->withSet(fn (): Response => $this->postForm('/reactions/' . ForumPostReactionSubject::TYPE . '/' . $post, ['reaction' => $code], $member));
    }

    /**
     * Runs the test with the reactions set whole, apart from the settings of the site: merged in,
     * a list of the site would keep its tail past the set of the test. A nested call keeps what the
     * outer one set.
     *
     * @param array<string, mixed> $settings
     */
    private function withSet(callable $test, array $settings = []): mixed
    {
        $outer = $this->reactions;
        $this->reactions = array_replace($outer, $settings);

        try {
            return $this->withConfig([], function () use ($test): mixed {
                $config = ConfigRepository::all();
                $config['johncms']['reactions'] = $this->reactions;
                ConfigRepository::init($config);

                return $test();
            });
        } finally {
            $this->reactions = $outer;
        }
    }

    private function topicPage(): string
    {
        return $this->withSet(fn (): string => (string) $this->handleRequest('/forum/talk/a-topic-' . $this->topic . '/')->getContent());
    }

    private function post(): int
    {
        $id = Fixture::insert('forum_messages', [
            'topic_id'  => $this->topic,
            'user_id'   => $this->author,
            'user_name' => 'Author',
            'date'      => time(),
            'text'      => 'A post',
        ]);
        $this->container()->get(ForumTopicStatsRecalculator::class)->recalculate($this->topic);

        return $id;
    }

    /** @return list<string> */
    private function codes(int $post): array
    {
        return Reaction::query()
            ->where('subject_type', ForumPostReactionSubject::TYPE)
            ->where('subject_id', $post)
            ->orderBy('reaction')
            ->pluck('reaction')
            ->all();
    }
}
