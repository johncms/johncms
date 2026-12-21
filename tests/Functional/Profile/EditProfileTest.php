<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Dom\HTMLDocument;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The owner of a profile edits the fields the form of the profile carries: the gender is a field
 * of the panel, so an ordinary user saves a profile without it.
 */
final class EditProfileTest extends FunctionalTestCase
{
    public function testAnOrdinaryUserSavesTheirProfileWithoutTheGender(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'Bilbo', 'sex' => 'm', 'imname' => 'Baggins', 'live' => 'The Shire', 'mail' => 'bilbo@example.com']);

        $form = (string) $this->handleRequest('/profile/' . $owner->id . '/edit', cookies: $this->actingAs($owner))->getContent();
        self::assertStringNotContainsString('name="sex"', $form);

        $response = $this->withConfig(['johncms' => ['user_email_confirmation' => 0]], fn (): Response => $this->postForm(
            '/profile/' . $owner->id . '/edit',
            [
                'imname'      => 'Baggins',
                'live'        => 'Bag End',
                'mail'        => 'bilbo@example.com',
                'mailvis'     => '0',
                'status'      => '',
                'dayb'        => '22',
                'monthb'      => '9',
                'yearofbirth' => '1968',
            ],
            $owner
        ));

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        $owner = User::query()->findOrFail($owner->id);
        self::assertSame('Bag End', $owner->live);
        self::assertSame('m', $owner->sex, 'The stored gender is kept when the form of the profile does not carry it.');
    }

    public function testAnOrdinaryUserCannotResetTheirOwnGenderOrOtherAdminFields(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'Frodo', 'sex' => 'f']);

        $this->postForm(
            '/profile/' . $owner->id . '/edit',
            [
                'imname'      => '',
                'live'        => '',
                'mail'        => 'frodo@example.com',
                'mailvis'     => '0',
                'status'      => '',
                'dayb'        => '1',
                'monthb'      => '1',
                'yearofbirth' => '1990',
                'name'        => 'Smeagol',
                'sex'         => 'm',
                'karma_off'   => '1',
                'admin_notes' => 'Nothing to see',
            ],
            $owner
        );

        $owner = User::query()->findOrFail($owner->id);
        self::assertSame('Frodo', $owner->name);
        self::assertSame('f', $owner->sex);
        self::assertFalse($owner->karma_off);
        self::assertNull($owner->admin_notes);
    }

    public function testWhatIsTypedIsStoredAsTypedAndEscapedOnce(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'Pippin', 'sex' => 'm', 'mail' => 'pippin@example.com']);
        $status = '\'Fool\' & <b>"Took"</b>';
        $form = [
            'imname'      => 'O\'Took',
            'live'        => 'Tuckborough & Co',
            'about'       => '<b>Second</b> "breakfast"',
            'mail'        => 'pippin@example.com',
            'www'         => 'https://example.com/?a=1&b=2',
            'status'      => $status,
            'dayb'        => '1',
            'monthb'      => '1',
            'yearofbirth' => '1990',
        ];

        // Saved twice: the second time what the form showed comes back.
        foreach ([1, 2] as $ignored) {
            $this->withConfig(['johncms' => ['user_email_confirmation' => 0]], fn (): Response => $this->postForm('/profile/' . $owner->id . '/edit', $form, $owner));
            $page = HTMLDocument::createFromString(
                (string) $this->handleRequest('/profile/' . $owner->id . '/edit', cookies: $this->actingAs($owner))->getContent(),
                LIBXML_NOERROR
            );
            $form['status'] = (string) $page->querySelector('#status')?->getAttribute('value');
            $form['about'] = (string) $page->querySelector('#about')?->textContent;
        }

        $stored = User::query()->findOrFail($owner->id);
        self::assertSame($status, $stored->status);
        self::assertSame('O\'Took', $stored->imname);
        self::assertSame('Tuckborough & Co', $stored->live);
        self::assertSame('<b>Second</b> "breakfast"', $stored->about);
        self::assertSame('https://example.com/?a=1&b=2', $stored->www);

        $profile = HTMLDocument::createFromString((string) $this->handleRequest('/profile/' . $owner->id, cookies: $this->actingAs($owner))->getContent(), LIBXML_NOERROR);
        self::assertSame($status, trim((string) $profile->querySelector('.site-profile__status span')?->textContent));
        $about = $profile->querySelector('.site-profile__about-body');
        self::assertSame('<b>Second</b> "breakfast"', trim((string) $about?->textContent));
        self::assertNull($about?->querySelector('b'), 'The field is text, not markup.');
    }

    public function testTheMigrationGivesTheEscapedFieldsTheirTextBack(): void
    {
        $escaped = FunctionalUserFactory::create(['name' => 'Merry']);
        $plain = FunctionalUserFactory::create(['name' => 'Sam']);
        Capsule::table('users')->where('id', $escaped->id)->update(['status' => '&macr;\\_(o)_/&amp;macr;', 'live' => 'A &amp;amp;#039;B&amp;amp;#039;', 'imname' => 'Merry']);
        Capsule::table('users')->where('id', $plain->id)->update(['status' => 'Salt & pepper; both', 'www' => 'https://example.com/?a=1&copy=2']);

        $migration = require ROOT_PATH . 'system/migrations/2026_12_21_221114_unescape_profile_fields.php';
        $migration->bind($this->container()->get(SchemaInterface::class), $this->container()->get(ConnectionInterface::class));
        $migration->up();

        $row = Capsule::table('users')->where('id', $escaped->id)->first(['status', 'live', 'imname']);
        self::assertSame(['status' => '¯\\_(o)_/¯', 'live' => "A 'B'", 'imname' => 'Merry'], (array) $row);
        $row = Capsule::table('users')->where('id', $plain->id)->first(['status', 'www']);
        self::assertSame(['status' => 'Salt & pepper; both', 'www' => 'https://example.com/?a=1&copy=2'], (array) $row);
    }

    public function testOnlyTheStatusIsEnoughAndTheContactsBecomeLinks(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'Rosie', 'sex' => 'f', 'jabber' => 'rosie@example.com']);

        $response = $this->save($owner, ['status' => 'Hi', 'telegram' => 'https://t.me/rosie_cotton', 'whatsapp' => '+7 (999) 123-45-67']);

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        $stored = User::query()->findOrFail($owner->id);
        self::assertSame(['Hi', 'rosie_cotton', '79991234567', 'rosie@example.com'], [$stored->status, $stored->telegram, $stored->whatsapp, $stored->jabber]);
        self::assertSame(0, (int) $stored->dayb);

        $profile = (string) $this->handleRequest('/profile/' . $owner->id, cookies: $this->actingAs($owner))->getContent();
        self::assertStringContainsString('<a href="https://t.me/rosie_cotton" rel="nofollow noopener">@rosie_cotton</a>', $profile);
        self::assertStringContainsString('<a href="https://wa.me/79991234567" rel="nofollow noopener">+79991234567</a>', $profile);
        $form = (string) $this->handleRequest('/profile/' . $owner->id . '/edit', cookies: $this->actingAs($owner))->getContent();
        self::assertStringContainsString('value="@rosie_cotton"', $form);
        self::assertStringContainsString('value="+79991234567"', $form);
    }

    public function testAnImpossibleBirthdayAndAWrongContactAreRefusedAndKeptInTheForm(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'Fatty', 'sex' => 'm']);

        $response = $this->save($owner, ['dayb' => '31', 'monthb' => '2', 'yearofbirth' => '1990', 'whatsapp' => '8 999 123-45-67', 'status' => str_repeat('a', 51)]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        self::assertSame('31', $page->querySelector('#birthday-day.is-invalid')?->getAttribute('value'));
        self::assertSame('2', $page->querySelector('#birthday-month option[selected]')?->getAttribute('value'));
        self::assertSame('8 999 123-45-67', $page->querySelector('#whatsapp.is-invalid')?->getAttribute('value'));
        self::assertNotNull($page->querySelector('#status.is-invalid'));
        self::assertSame(0, (int) User::query()->findOrFail($owner->id)->dayb);
    }

    public function testTheNotesAreSeenAndChangedOnlyByWhoeverMayReadThem(): void
    {
        $member = FunctionalUserFactory::create(['name' => 'Ted', 'sex' => 'm', 'admin_notes' => 'Keeps arguing']);
        $editor = FunctionalUserFactory::createWithPermissions([CorePermissions::USERS_PROFILE_EDIT], level: 20);
        $uri = '/profile/' . $member->id . '/edit';

        $form = (string) $this->handleRequest($uri, cookies: $this->actingAs($editor))->getContent();
        self::assertStringNotContainsString('Keeps arguing', $form);
        self::assertStringNotContainsString('name="admin_notes"', $form);
        $this->save($member, ['name' => 'Ted', 'status' => 'Saved', 'admin_notes' => 'Gone'], $editor);
        $stored = User::query()->findOrFail($member->id);
        self::assertSame(['Saved', 'Keeps arguing'], [$stored->status, $stored->admin_notes]);

        $reader = FunctionalUserFactory::createWithPermissions([CorePermissions::USERS_PROFILE_EDIT, CorePermissions::USERS_NOTES_VIEW], level: 20);
        self::assertStringContainsString('Keeps arguing', (string) $this->handleRequest($uri, cookies: $this->actingAs($reader))->getContent());
        $this->save($member, ['name' => 'Ted', 'admin_notes' => 'Changed'], $reader);
        self::assertSame('Changed', User::query()->findOrFail($member->id)->admin_notes);
    }

    /** @param array<string, string> $fields */
    private function save(User $member, array $fields, ?User $editor = null): Response
    {
        return $this->withConfig(
            ['johncms' => ['user_email_confirmation' => 0]],
            fn (): Response => $this->postForm('/profile/' . $member->id . '/edit', $fields, $editor ?? $member)
        );
    }
}
