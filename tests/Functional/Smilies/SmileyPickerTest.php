<?php

declare(strict_types=1);

namespace Tests\Functional\Smilies;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

/**
 * The smilies the picker of the editor offers: to a guest, to a member with a set of their own,
 * and to the staff.
 */
final class SmileyPickerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SmileyFixture::standard($this->container());
    }

    public function testAGuestGetsTheSetsEveryoneMayUse(): void
    {
        $sets = $this->sets();

        self::assertSame(['Simple', 'Emotions'], array_column($sets, 'title'));
        self::assertSame([':aaa:', ':ah:', ':lol:'], array_column($sets[1]['smilies'], 'code'));
        self::assertStringStartsWith('/upload/smilies/', $sets[1]['smilies'][0]['url']);
    }

    public function testAMemberGetsTheirOwnSetFirst(): void
    {
        $member = FunctionalUserFactory::create(['smileys' => serialize(['aaa', 'ban'])]);

        $sets = $this->sets($member);

        self::assertSame('my', $sets[0]['id']);
        self::assertSame([':aaa:'], array_column($sets[0]['smilies'], 'code'));
        self::assertNotContains('Staff', array_column($sets, 'title'));
    }

    public function testTheStaffGetTheirSmilies(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::SMILIES_ADMIN_USE], ['smileys' => serialize(['ban'])]);

        $sets = $this->sets($moderator);

        self::assertSame([':ban:'], array_column($sets[0]['smilies'], 'code'));
        self::assertSame('Staff', end($sets)['title']);
    }

    public function testTheBrowserKeepsTheListOfTheVersionTheEditorAsksFor(): void
    {
        $url = $this->editorUrl();
        self::assertMatchesRegularExpression('#^/smilies/picker\?v=[0-9a-f]{12}$#', $url);

        $current = $this->handleRequest($url);
        self::assertSame(Response::HTTP_OK, $current->getStatusCode());
        self::assertTrue($current->headers->hasCacheControlDirective('immutable'));
        self::assertSame('31536000', $current->headers->getCacheControlDirective('max-age'));
        self::assertTrue($current->headers->hasCacheControlDirective('private'));

        $old = $this->handleRequest('/smilies/picker?v=000000000000');
        self::assertSame(Response::HTTP_OK, $old->getStatusCode());
        self::assertTrue($old->headers->hasCacheControlDirective('no-cache'));
        self::assertFalse($old->headers->hasCacheControlDirective('immutable'));
    }

    public function testTheVersionChangesWithTheSetOfAMember(): void
    {
        $member = FunctionalUserFactory::create(['smileys' => serialize(['aaa'])]);
        $before = $this->editorUrl($member);

        User::query()->where('id', $member->id)->update(['smileys' => serialize(['aaa', 'ah'])]);

        self::assertNotSame($before, $this->editorUrl($member));
        self::assertNotSame($before, $this->editorUrl());
    }

    private function editorUrl(?User $visitor = null): string
    {
        $content = (string) $this->handleRequest('/guestbook/', cookies: $visitor === null ? [] : $this->actingAs($visitor))->getContent();
        self::assertSame(1, preg_match('#data-smilies-url="([^"]+)"#', $content, $match));

        return html_entity_decode($match[1]);
    }

    /** @return list<array{id: string, title: string, smilies: list<array{code: string, url: string}>}> */
    private function sets(?User $visitor = null): array
    {
        $response = $this->handleRequest('/smilies/picker', cookies: $visitor === null ? [] : $this->actingAs($visitor));
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR)['sets'];
    }
}
