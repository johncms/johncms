<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;
use Johncms\Modules\Profile\Application\Comments\ProfileGuestbookCommentSubject;
use Johncms\System\Users\UserConfig;
use Johncms\Users\PublicProfiles;
use Johncms\Users\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The card of a member for guests: only where the site and the member allow it, and nothing in it
 * that was written for members.
 */
final class PublicProfileTest extends FunctionalTestCase
{
    private const array PRIVATE_DATA = [
        'imname'    => 'Secretname',
        'mail'      => 'secret@example.org',
        'mibile'    => '79990001122',
        'telegram'  => 'secrettelegram',
        'www'       => 'https://secret.example.org',
        'name_lat'  => 'secretlogin',
        'mailvis'   => 1,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // The avatars live in the folders of the site under the id of the account.
        Fixture::startIdsAtRandom('users');
    }

    public function testTheCardIsClosedUntilTheSiteOpensIt(): void
    {
        $member = FunctionalUserFactory::create();

        self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest('/profile/' . $member->id . '/')->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->open('/profile/' . $member->id . '/')->getStatusCode());
    }

    public function testAGuestSeesTheWorksAndNothingPersonal(): void
    {
        $member = FunctionalUserFactory::create(['name' => 'Frodo', 'datereg' => 1_500_000_000] + self::PRIVATE_DATA);
        $topic = $this->topic($member);
        $this->topic($member, deleted: true, name: 'Hidden topic');

        $html = (string) $this->open('/profile/' . $member->id . '/')->getContent();
        $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        self::assertSame(['Frodo'], array_map(static fn (Element $heading): string => (string) $heading->textContent, iterator_to_array($page->querySelectorAll('h1'))));
        self::assertStringStartsWith('Frodo — ', (string) $page->title);
        $description = (string) $page->querySelector('meta[name="description"]')?->getAttribute('content');
        self::assertStringStartsWith('Frodo. ', $description);
        self::assertStringContainsString('1 ' . dn__('forum', 'forum post', 'forum posts', 1), $description);
        self::assertSame('summary', $page->querySelector('meta[name="twitter:card"]')?->getAttribute('content'));
        $post = Capsule::table('forum_messages')->where('topic_id', $topic)->value('id');
        self::assertNotNull($page->querySelector('a[href="/forum/post/' . $post . '/"]'));
        self::assertStringNotContainsString('Hidden topic', $html);
        $figures = [];
        foreach ($page->querySelectorAll('.site-profile-hero__figures > div') as $figure) {
            $figures[] = $figure->querySelector('dd')?->textContent . ' ' . $figure->querySelector('dt')?->textContent;
        }
        self::assertSame(['1 ' . dn__('forum', 'post', 'posts', 1), '1 ' . dn__('forum', 'topic', 'topics', 1)], $figures);
        foreach (self::PRIVATE_DATA as $field => $value) {
            if ($value !== 1) {
                self::assertStringNotContainsString($value, $html, $field);
            }
        }
        self::assertStringEndsWith('/profile/' . $member->id . '/', (string) $page->querySelector('link[rel="canonical"]')?->getAttribute('href'));
        self::assertNull($page->querySelector('meta[name="robots"]'));

        $node = $this->node($page, 'ProfilePage');
        self::assertSame('Frodo', $node['mainEntity']['name']);
        self::assertSame(1, $node['mainEntity']['agentInteractionStatistic']['userInteractionCount'], 'A post of a deleted topic is not counted.');
        self::assertArrayNotHasKey('image', $node['mainEntity'], 'No placeholder in place of an avatar.');
    }

    public function testTheWayToAProfileGoesThroughTheListOfMembers(): void
    {
        $member = FunctionalUserFactory::create(['name' => 'Frodo']);
        $uri = '/profile/' . $member->id . '/';
        $chain = static function (Response $response): array {
            $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

            return array_map(
                static fn (Element $item): string => ($item->querySelector('a')?->getAttribute('href') ?? '') . '|' . trim((string) $item->textContent),
                array_slice(iterator_to_array($page->querySelectorAll('.breadcrumb-item')), 1)
            );
        };
        $list = '/community/|' . d__('community', 'Users');

        self::assertSame([$list, '|Frodo'], $chain($this->open($uri)));
        self::assertSame([$list, '|Frodo'], $chain($this->handleRequest('/profile/' . $member->id, cookies: $this->actingAs(FunctionalUserFactory::create()))));
        self::assertCount(1, $chain($this->handleRequest('/profile/' . $member->id, cookies: $this->actingAs($member))), 'The own profile is not looked for in the list.');
    }

    public function testTheDetailsAreTheChoiceOfTheMember(): void
    {
        $details = ['live' => 'Hobbiton', 'about' => 'Ring bearer https://spam.example.org', 'sex' => 'm', 'lastdate' => 1_600_000_000, 'status' => 'On the road'];
        $silent = FunctionalUserFactory::create($details + ['set_user' => serialize([])]);
        $open = FunctionalUserFactory::create($details + ['set_user' => serialize(UserConfig::NEW_ACCOUNT)]);

        $closed = (string) $this->open('/profile/' . $silent->id . '/')->getContent();
        self::assertStringContainsString('On the road', $closed);
        foreach (['Hobbiton', 'Ring bearer', '2020'] as $detail) {
            self::assertStringNotContainsString($detail, $closed);
        }

        $html = (string) $this->open('/profile/' . $open->id . '/')->getContent();
        foreach (['Hobbiton', 'Ring bearer', '2020'] as $detail) {
            self::assertStringContainsString($detail, $html);
        }
        $link = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('.site-profile__about a');
        self::assertNull(HTMLDocument::createFromString($closed, LIBXML_NOERROR)->querySelector('.site-profile__facts'), 'No empty card in place of the details.');
        self::assertSame('ugc nofollow noopener', $link?->getAttribute('rel'));
    }

    public function testTheKarmaIsGivenAsNumbersAlone(): void
    {
        $member = FunctionalUserFactory::create(['karma_plus' => 7, 'karma_minus' => 2]);
        $uri = '/profile/' . $member->id . '/';
        $page = fn (int $on): HTMLDocument => $this->withConfig(
            ['johncms' => ['karma' => ['on' => $on]]],
            fn (): HTMLDocument => HTMLDocument::createFromString((string) $this->open($uri)->getContent(), LIBXML_NOERROR)
        );

        $karma = $page(1)->querySelector('.site-profile-karma');
        self::assertSame('5', $karma?->querySelector('.site-profile-karma__points')?->textContent);
        self::assertNull($karma->querySelector('a'));
        self::assertNull($page(0)->querySelector('.site-profile-karma'));
    }

    public function testTheCommentsOfClosedDiscussionsAreNotCounted(): void
    {
        $member = FunctionalUserFactory::create();
        $this->open('/profile/' . $member->id . '/');
        $article = Fixture::insert('library_texts', ['name' => 'Open', 'premod' => 1]);
        $hidden = Fixture::insert('library_texts', ['name' => 'Waiting', 'premod' => 0]);
        foreach ([[LibraryCommentSubject::TYPE, $article], [LibraryCommentSubject::TYPE, $hidden], [ProfileGuestbookCommentSubject::TYPE, $member->id]] as [$type, $id]) {
            Fixture::insert('comments', ['subject_type' => $type, 'subject_id' => $id, 'user_id' => $member->id, 'text' => 'Words', 'created_at' => date('Y-m-d H:i:s')]);
        }

        $this->open('/profile/' . $member->id . '/');

        self::assertSame(1, di(CommentsService::class)->countVisibleOf($member->id));
    }

    public function testTheArticlesAndFilesAreListedWithoutTheForum(): void
    {
        $author = FunctionalUserFactory::create();
        $section = Fixture::insert('library_cats', ['name' => 'Shelf', 'slug' => 'shelf', 'parent' => 0]);
        $article = ['cat_id' => $section, 'uploader_id' => $author->id, 'premod' => 1, 'active' => 1, 'time' => time()];
        $shown = Fixture::insert('library_texts', ['name' => 'Shown article', 'slug' => 'shown', 'announce' => 'Announced', 'text' => '<p>Not this</p>'] + $article);
        Fixture::insert('library_texts', ['name' => 'Silent article', 'slug' => 'silent', 'announce' => '', 'text' => '<p>First <b>lines</b></p>'] + ['time' => time() - 60] + $article);
        Fixture::insert('library_texts', ['name' => 'Waiting article', 'slug' => 'waiting', 'premod' => 0] + $article);
        Fixture::insert('library_texts', ['name' => 'Lost article', 'slug' => 'lost', 'cat_id' => 999999] + $article);
        $file = ['refid' => 0, 'user_id' => $author->id, 'type' => 2, 'active' => 1, 'time' => time()];
        Fixture::insert('download__files', ['rus_name' => 'Hidden file', 'slug' => 'hidden', 'active' => 0] + $file);
        foreach (range(1, 11) as $number) {
            Fixture::insert('download__files', ['rus_name' => 'Shown file', 'slug' => 'file-' . $number, 'name' => 'file.zip', 'about' => '<p>What it <b>does</b></p>'] + $file);
        }

        $uri = '/profile/' . $author->id . '/';
        $html = (string) $this->open($uri)->getContent();
        $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        self::assertNotNull($page->querySelector('a[href="/library/shelf/shown-' . $shown . '/"]'));
        self::assertCount(6, $page->querySelectorAll('.site-profile-works__row--cover a[href^="/downloads/file-"]'));
        $row = $page->querySelector('.site-profile-works__row--cover');
        self::assertSame('What it does', $row?->querySelector('.site-profile-works__text')?->textContent);
        self::assertNotNull($row->querySelector('.site-profile-works__cover svg'), 'A file without a picture has the icon of its type.');
        self::assertNotNull($page->querySelector('a[href="/downloads/user-files/' . $author->id . '/"]'));
        self::assertSame(['Announced', 'First lines'], array_map(
            static fn (Element $text): string => (string) $text->textContent,
            iterator_to_array($page->querySelectorAll('.site-profile-works__row:not(.site-profile-works__row--cover) .site-profile-works__text'))
        ), 'The start of the text stands in for a missing announce.');
        foreach (['Waiting article', 'Lost article', 'Hidden file'] as $closed) {
            self::assertStringNotContainsString($closed, $html);
        }
        self::assertNull($page->querySelector('meta[name="robots"]'), 'The works are enough for the index.');
        self::assertSame(13, $this->node($page, 'ProfilePage')['mainEntity']['agentInteractionStatistic']['userInteractionCount']);

        $this->topic($author);
        $page = HTMLDocument::createFromString((string) $this->open($uri)->getContent(), LIBXML_NOERROR);
        $sections = [];
        foreach ($page->querySelectorAll('.site-profile-block') as $block) {
            $sections[] = explode('/', (string) $block->querySelector('li a')?->getAttribute('href'))[1];
        }
        self::assertSame(['forum', 'library', 'downloads'], $sections);
    }

    public function testTheLatestPostOfEachTopicIsListedWhoeverStartedIt(): void
    {
        $member = FunctionalUserFactory::create();
        $own = $this->topic($member);
        $others = $this->topic(FunctionalUserFactory::create(), name: 'Others topic');
        $post = static fn (int $topic, string $text, int $deleted = 0): int => Fixture::insert('forum_messages', [
            'topic_id'  => $topic,
            'user_id'   => $member->id,
            'user_name' => $member->name,
            'date'      => time(),
            'text'      => $text,
            'deleted'   => $deleted,
        ]);
        $post($others, '<p>Older words</p>');
        $latest = $post($others, '<blockquote>Quoted</blockquote><p>Latest <b>words</b></p>');
        $post($others, '<p>Deleted words</p>', 1);
        $newest = $post($own, '<p>Newest words</p>');

        $page = HTMLDocument::createFromString((string) $this->open('/profile/' . $member->id . '/')->getContent(), LIBXML_NOERROR);
        $rows = [];
        foreach ($page->querySelectorAll('.site-profile-works__row') as $row) {
            $rows[] = [$row->querySelector('a')?->getAttribute('href'), $row->querySelector('a')?->textContent, $row->querySelector('.site-profile-works__text')?->textContent];
        }

        self::assertSame([
            ['/forum/post/' . $newest . '/', 'Open topic', 'Newest words'],
            ['/forum/post/' . $latest . '/', 'Others topic', 'Latest words'],
        ], $rows);
    }

    public function testTheCuratedTopicsOfOthersAreListed(): void
    {
        $curator = FunctionalUserFactory::create();
        $this->topic($curator);
        $others = $this->topic(FunctionalUserFactory::create(), name: 'Curated topic');
        Capsule::table('forum_topic')->where('id', $others)->update(['curators' => serialize([$curator->id => 'Curator'])]);
        // The id stands in the name of somebody else only.
        $fake = $this->topic(FunctionalUserFactory::create(), name: 'Fake topic');
        Capsule::table('forum_topic')->where('id', $fake)->update(['curators' => serialize([1 => 'i:' . $curator->id . ';s:1'])]);

        $html = (string) $this->open('/profile/' . $curator->id . '/')->getContent();

        self::assertStringContainsString('curated-topic-' . $others, $html);
        self::assertStringNotContainsString('fake-topic-', $html);
    }

    public function testACardWithoutWorksStaysOutOfTheIndex(): void
    {
        $member = FunctionalUserFactory::create();
        $page = HTMLDocument::createFromString((string) $this->open('/profile/' . $member->id . '/')->getContent(), LIBXML_NOERROR);

        self::assertSame('noindex,follow', $page->querySelector('meta[name="robots"]')?->getAttribute('content'));
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('closedAccounts')]
    public function testAClosedCardIsRefusedAndNotLinked(array $attributes): void
    {
        $member = FunctionalUserFactory::create($attributes);
        $topic = $this->topic($member);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->open('/profile/' . $member->id . '/')->getStatusCode());

        $page = HTMLDocument::createFromString((string) $this->open('/forum/talk/open-topic-' . $topic . '/')->getContent(), LIBXML_NOERROR);
        self::assertNull($page->querySelector('a[href^="/profile/"]'));
        self::assertArrayNotHasKey('url', $this->node($page, 'DiscussionForumPosting')['author']);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function closedAccounts(): iterable
    {
        yield 'the member hid it' => [['set_user' => serialize(['publicProfile' => false])]];
        yield 'waiting for confirmation' => [['preg' => 0]];
    }

    public function testAMissingAccountIsRefusedLikeAClosedOne(): void
    {
        self::assertSame(Response::HTTP_FORBIDDEN, $this->open('/profile/999999999/')->getStatusCode());
    }

    public function testTheOtherPagesOfTheProfileStayClosed(): void
    {
        $member = FunctionalUserFactory::create();
        foreach (['/activity', '/karma', '/guestbook', '/bans'] as $page) {
            self::assertSame(Response::HTTP_FORBIDDEN, $this->open('/profile/' . $member->id . $page)->getStatusCode(), $page);
        }
    }

    public function testTheAuthorOfATopicLeadsToTheCard(): void
    {
        $member = FunctionalUserFactory::create();
        $uri = '/forum/talk/open-topic-' . $this->topic($member) . '/';
        $card = '/profile/' . $member->id . '/';

        $guest = HTMLDocument::createFromString((string) $this->open($uri)->getContent(), LIBXML_NOERROR);
        self::assertNotNull($guest->querySelector('.site-comment a[href="' . $card . '"]'));
        self::assertStringEndsWith($card, $this->node($guest, 'DiscussionForumPosting')['author']['url']);
        self::assertStringStartsWith('http', $this->node($guest, 'DiscussionForumPosting')['author']['url']);

        $closed = HTMLDocument::createFromString((string) $this->handleRequest($uri)->getContent(), LIBXML_NOERROR);
        self::assertNull($closed->querySelector('a[href^="/profile/"]'));
        self::assertArrayNotHasKey('url', $this->node($closed, 'DiscussionForumPosting')['author']);
    }

    public function testAMemberHidesTheCardAndAResetDoesNotPublishIt(): void
    {
        $member = FunctionalUserFactory::create();
        $form = ['timeshift' => '0', 'fieldHeight' => '3', 'kmess' => '10'];

        $this->withCards(fn (): Response => $this->postForm('/profile/settings', $form + ['publicProfile' => '1'], $member));
        self::assertTrue($this->isOpen($member));

        $this->withCards(fn (): Response => $this->postForm('/profile/settings', $form, $member));
        self::assertFalse($this->isOpen($member));

        $this->postForm('/profile/settings', $form, $member);
        self::assertFalse($this->isOpen($member), 'A form without the question leaves the choice.');

        $this->postForm('/profile/settings/reset', [], $member);
        self::assertFalse($this->isOpen($member));

        $this->postForm('/admin/users/' . $member->id . '/reset-settings', [], FunctionalUserFactory::createSupervisor());
        self::assertFalse($this->isOpen($member), 'Nor does a reset by the staff.');
    }

    public function testTheDetailsAreSwitchedInTheSettings(): void
    {
        $member = FunctionalUserFactory::create();
        $details = static fn (): bool => User::query()->findOrFail($member->id)->set_user->privacy()['publicDetails'];
        $form = ['timeshift' => '0', 'fieldHeight' => '3', 'kmess' => '10', 'publicProfile' => '1'];

        $this->withCards(fn (): Response => $this->postForm('/profile/settings', $form + ['publicDetails' => '1'], $member));
        self::assertTrue($details());

        $this->postForm('/profile/settings/reset', [], $member);
        self::assertTrue($details());

        $this->withCards(fn (): Response => $this->postForm('/profile/settings', $form, $member));
        self::assertFalse($details());
    }

    private function isOpen(User $member): bool
    {
        $profiles = new PublicProfiles();

        return $this->withCards(static fn (): bool => $profiles->isOpen($member->id));
    }

    private function open(string $uri): Response
    {
        return $this->withCards(fn (): Response => $this->handleRequest($uri));
    }

    /**
     * @template T
     * @param callable(): T $test
     * @return T
     */
    private function withCards(callable $test): mixed
    {
        return $this->withConfig(['johncms' => ['public_profiles' => true]], $test);
    }

    /** @return array<string, mixed> */
    private function node(HTMLDocument $page, string $type): array
    {
        $script = (string) $page->querySelector('script[type="application/ld+json"]')?->textContent;
        foreach (json_decode($script, true, flags: JSON_THROW_ON_ERROR)['@graph'] as $node) {
            if ($node['@type'] === $type) {
                return $node;
            }
        }

        self::fail('No ' . $type . ' on the page.');
    }

    private function topic(User $author, bool $deleted = false, string $name = 'Open topic'): int
    {
        $section = Capsule::table('forum_sections')->where('slug', 'talk')->value('id')
            ?? Fixture::insert('forum_sections', ['name' => 'Talk', 'slug' => 'talk', 'parent' => 0, 'section_type' => 1, 'description' => '']);
        $topic = Fixture::insert('forum_topic', [
            'section_id'     => $section,
            'name'           => $name,
            'slug'           => str_replace(' ', '-', strtolower($name)),
            'user_id'        => $author->id,
            'user_name'      => $author->name,
            'post_count'     => 1,
            'mod_post_count' => 1,
            'last_post_date' => time(),
            'deleted'        => $deleted ? 1 : 0,
        ]);
        Fixture::insert('forum_messages', ['topic_id' => $topic, 'user_id' => $author->id, 'user_name' => $author->name, 'date' => time(), 'text' => '<p>Words</p>']);

        return $topic;
    }
}
