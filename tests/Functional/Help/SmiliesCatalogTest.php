<?php

declare(strict_types=1);

namespace Tests\Functional\Help;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

/** The catalogue of the smilies and the set a member keeps. */
final class SmiliesCatalogTest extends FunctionalTestCase
{
    private SmileyFixture $smilies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->smilies = new SmileyFixture($this->container());
    }

    public function testTheSetsOfTheStaffAreShownToTheStaffAlone(): void
    {
        $this->smilies->set('Animals', [':cat:']);
        $staff = $this->smilies->set('Staff', [':ban:'], staff: true);
        $url = '/help/smilies/' . $staff->id . '/';

        self::assertSame(['Animals'], $this->sets(null));
        self::assertSame(404, $this->handleRequest($url)->getStatusCode());

        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::SMILIES_ADMIN_USE]);
        self::assertSame(['Animals', 'Staff'], $this->sets($moderator));
        self::assertSame(200, $this->handleRequest($url, cookies: $this->actingAs($moderator))->getStatusCode());
    }

    public function testAMemberPicksSmiliesAndTakesThemOut(): void
    {
        $set = $this->smilies->set('Animals', [':cat:', ':dog:', ':)']);
        $this->smilies->set('Staff', [':ban:'], staff: true);
        $member = FunctionalUserFactory::create();

        $response = $this->postForm('/help/smilies/set/?set=' . $set->id . '&page=2', ['add' => '1', 'add_sm' => ['dog', ':)', 'ban', 'unknown']], $member);

        self::assertSame('/help/smilies/' . $set->id . '/?page=2', $response->headers->get('Location'));
        self::assertSame(['dog', ':)'], $this->picked($member));
        $page = $this->page('/help/smilies/' . $set->id . '/', $member);
        self::assertNotNull($page->querySelector('input[value="dog"][disabled]'));
        self::assertNotNull($page->querySelector('input[value="cat"]:not([disabled])'));

        $this->postForm('/help/smilies/set/', ['delete' => '1', 'delete_sm' => ['dog']], $member);

        self::assertSame([':)'], $this->picked($member));
    }

    public function testARenamedSmileyStaysInTheSetOfAMemberAndIsNotAddedTwice(): void
    {
        $set = $this->smilies->set('Animals', [':cat:', ':dog:']);
        $member = FunctionalUserFactory::create(['smileys' => serialize(['cat'])]);
        $this->smilies->repository->replaceCodes($this->smilies->smiley(':cat:')->id, ':kitty:', [':cat:']);
        $this->smilies->set('Refreshes the map');

        self::assertSame('kitty', $this->page('/help/smilies/my/', $member)->querySelector('input[name="delete_sm[]"]')?->getAttribute('value'));

        $this->postForm('/help/smilies/set/?set=' . $set->id, ['add' => '1', 'add_sm' => ['kitty', 'dog']], $member);

        self::assertSame(['kitty', 'dog'], $this->picked($member));
    }

    /** @return list<string> */
    private function sets(?User $visitor): array
    {
        $names = [];
        foreach ($this->page('/help/smilies/', $visitor)->querySelectorAll('.site-help-set__name') as $name) {
            $names[] = trim((string) $name->textContent);
        }

        return $names;
    }

    private function page(string $uri, ?User $visitor): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $visitor === null ? [] : $this->actingAs($visitor));
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }

    /**
     * @return list<string>
     * @phpstan-impure
     */
    private function picked(User $member): array
    {
        return array_values(User::query()->findOrFail($member->id)->smileys);
    }
}
