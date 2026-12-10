<?php

declare(strict_types=1);

namespace Tests\Functional\Smilies;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The smilies the picker of the editor offers: to a guest, to a member with a set of their own,
 * and to the staff.
 */
final class SmileyPickerTest extends FunctionalTestCase
{
    public function testAGuestGetsTheSetsEveryoneMayUse(): void
    {
        $sets = $this->sets();
        $ids = array_column($sets, 'id');

        self::assertSame('simply', $ids[0]);
        self::assertContains('user/emotions', $ids);
        self::assertNotContains('admin', $ids);
        self::assertNotContains('my', $ids);

        // Whatever pictures the folder holds: a code of the catalogue in Latin letters, and the
        // picture of the folder it was taken from.
        $emotions = $sets[array_search('user/emotions', $ids, true)]['smilies'];
        self::assertNotEmpty($emotions);
        foreach ($emotions as $smiley) {
            self::assertMatchesRegularExpression('#^:[A-Za-z0-9_\-]+:$#', $smiley['code']);
            self::assertStringStartsWith('/assets/emoticons/user/emotions/', $smiley['url']);
        }
    }

    public function testAMemberGetsTheirOwnSetFirst(): void
    {
        $member = FunctionalUserFactory::create(['smileys' => serialize(['aaa', 'ban'])]);

        $sets = $this->sets($member);

        self::assertSame('my', $sets[0]['id']);
        self::assertSame([':aaa:'], array_column($sets[0]['smilies'], 'code'));
        self::assertNotContains('admin', array_column($sets, 'id'));
    }

    public function testTheStaffGetTheirSmilies(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::SMILIES_ADMIN_USE], ['smileys' => serialize(['ban'])]);

        $sets = $this->sets($moderator);

        self::assertSame([':ban:'], array_column($sets[0]['smilies'], 'code'));
        self::assertSame('admin', end($sets)['id']);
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
