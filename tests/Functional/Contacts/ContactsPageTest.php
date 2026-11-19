<?php

declare(strict_types=1);

namespace Tests\Functional\Contacts;

use Illuminate\Database\Capsule\Manager as Capsule;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The contacts of the site and the feedback form.
 */
final class ContactsPageTest extends FunctionalTestCase
{
    private const array SETTINGS = [
        'johncms' => [
            'contacts_form_enabled'  => 1,
            'contacts_email'         => 'team@example.com',
            'contacts_phone'         => '+7 (900) 000-00-00',
            'contacts_socials'       => [['title' => 'Chat', 'url' => 'https://chat.example.com']],
            'contacts_working_hours' => ['en' => '9 to 5', 'ru' => '9 to 5'],
        ],
    ];

    public function testThePageShowsTheWaysToReachTheSiteBesideTheForm(): void
    {
        $page = (string) $this->withConfig(self::SETTINGS, fn () => $this->handleRequest('/contacts/'))->getContent();

        self::assertStringContainsString('site-contacts--split', $page);
        self::assertStringContainsString('href="mailto:team@example.com"', $page);
        self::assertStringContainsString('href="tel:+79000000000"', $page);
        self::assertStringContainsString('href="https://chat.example.com"', $page);
        self::assertStringContainsString('9 to 5', $page);
        self::assertStringContainsString('name="message"', $page);
    }

    public function testAMemberSendsAMessageUnderTheNameOfTheirAccount(): void
    {
        $member = FunctionalUserFactory::create(['name' => 'Member']);

        $page = $this->withConfig(self::SETTINGS, function () use ($member): string {
            $form = (string) $this->handleRequest('/contacts/', cookies: $this->actingAs($member))->getContent();
            self::assertMatchesRegularExpression('#id="contact-name" value="Member" readonly#', $form);

            $this->postForm('/contacts/', ['name' => 'Someone else', 'email' => 'member@example.com', 'message' => 'A question about the site'], $member);

            return (string) $this->handleRequest('/contacts/', cookies: $this->actingAs($member))->getContent();
        });

        self::assertSame('Member', Capsule::table('contact_messages')->value('name'));
        self::assertStringContainsString('data-toast="success"', $page);
    }

    public function testAPageWithNothingToShowSaysSo(): void
    {
        $page = (string) $this->withConfig(['johncms' => ['contacts_form_enabled' => 0, 'contacts_email' => '', 'contacts_phone' => '', 'contacts_socials' => '', 'contacts_address' => '', 'contacts_working_hours' => '']], fn () => $this->handleRequest('/contacts/'))->getContent();

        self::assertStringContainsString('site-empty-state', $page);
    }
}
