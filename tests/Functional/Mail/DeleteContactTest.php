<?php

declare(strict_types=1);

namespace Tests\Functional\Mail;

use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * Deleting a contact asks first, naming who goes, and clears the conversation for the one who
 * deletes only.
 */
final class DeleteContactTest extends FunctionalTestCase
{
    public function testTheQuestionNamesTheContactAndTheConversationIsClearedOnlyForTheOwner(): void
    {
        $owner = FunctionalUserFactory::create();
        $contact = FunctionalUserFactory::create(['name' => 'Departing_friend']);
        Fixture::insert('cms_contact', ['user_id' => $owner->id, 'from_id' => $contact->id, 'time' => time()]);
        $dialogs = di(DialogRepositoryInterface::class);
        $dialogs->append($contact->id, $owner->id, 'Hello', time());
        $cookies = $this->actingAs($owner);

        $page = (string) $this->handleRequest('/mail/delete-contact/' . $contact->id, cookies: $cookies)->getContent();
        self::assertStringContainsString('Departing_friend', $page);
        self::assertStringNotContainsString('&lt;br&gt;', $page);

        $deleted = $this->handleRequest(
            '/mail/delete-contact/' . $contact->id,
            'POST',
            $this->withCsrfToken(['submit' => '1']),
            cookies: $cookies,
        );
        self::assertSame(303, $deleted->getStatusCode());
        self::assertSame('/mail/contacts', $deleted->headers->get('Location'));
        self::assertSame(0, $dialogs->counts($owner->id)['dialogs']);
        self::assertSame(1, $dialogs->counts($contact->id)['dialogs']);
    }
}
