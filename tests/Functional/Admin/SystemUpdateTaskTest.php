<?php

declare(strict_types=1);

namespace Tests\Functional\Admin;

use Dom\HTMLDocument;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Updates\SystemUpdateStateInterface;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/** An unfinished update leads to one page with one button, and not to the list of the tasks. */
final class SystemUpdateTaskTest extends FunctionalTestCase
{
    private const string URL = '/admin/update';

    public function testTheNoticeLeadsToThePageThatFinishesTheUpdate(): void
    {
        $admin = FunctionalUserFactory::createSupervisor();
        self::assertNull($this->page('/admin/maintenance', $admin)->querySelector('.alert a[href="/admin/update"]'));

        $state = $this->container()->get(SystemUpdateStateInterface::class);
        $state->begin();

        try {
            self::assertNotNull($this->page('/admin/maintenance', $admin)->querySelector('.alert a[href="/admin/update"]'));

            $page = $this->page(self::URL, $admin);
            self::assertNull($page->querySelector('.alert a[href="/admin/update"]'), 'The page does not lead to itself.');
            self::assertSame(
                'system:update',
                $page->querySelector('form[action="/admin/update/run"] input[name="command"]')?->getAttribute('value')
            );
            self::assertStringEndsWith(
                'system/bin/console system:update',
                (string) $page->querySelector('#system-update-command')?->getAttribute('value')
            );
        } finally {
            $state->complete();
        }
    }

    public function testASiteThatIsUpToDateHasNothingToRun(): void
    {
        $admin = FunctionalUserFactory::createSupervisor();

        self::assertNull($this->page(self::URL, $admin)->querySelector('form[action="/admin/update/run"]'));

        $response = $this->postForm(self::URL . '/run', ['command' => 'system:update'], $admin);
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame(self::URL, $response->headers->get('Location'));

        $status = $this->handleRequest(self::URL . '/status', cookies: $this->actingAs($admin));
        self::assertSame('{"running":false}', $status->getContent());
    }

    /** Applied alone, the migrations leave the update unfinished: people pressed the wrong one. */
    public function testTheListOfTasksHasNoPartsOfTheUpdate(): void
    {
        $page = $this->page('/admin/maintenance', FunctionalUserFactory::createSupervisor());

        self::assertNotNull($page->querySelector('input[name="command"][value="cache:clear"]'));
        self::assertNull($page->querySelector('input[name="command"][value="migrate"]'));
        self::assertNull($page->querySelector('input[name="command"][value="system:update"]'));
        self::assertNotNull($page->querySelector('.admin-page a[href="/admin/update"]'));
    }

    public function testThePageIsForThoseWhoManageTheSettings(): void
    {
        $moderator = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS], level: 60);

        foreach ([self::URL, self::URL . '/status'] as $url) {
            self::assertSame(Response::HTTP_FORBIDDEN, $this->handleRequest($url, cookies: $this->actingAs($moderator))->getStatusCode());
        }
        self::assertSame(Response::HTTP_FORBIDDEN, $this->postForm(self::URL . '/run', ['command' => 'system:update'], $moderator)->getStatusCode());
    }

    private function page(string $url, User $visitor): HTMLDocument
    {
        $response = $this->handleRequest($url, cookies: $this->actingAs($visitor));
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
