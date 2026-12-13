<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Modules\News\Application\Services\NewsPermissions;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouteCollection;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * The gate a route declares with Route::permission(), end to end.
 *
 * These routes used not to exist for a visitor who was not allowed them — the condition around
 * their declaration was evaluated per request, against the visitor. They are declared once now,
 * and the refusal comes from the pipeline; this is what pins that the two are wired together.
 */
final class RoutePermissionTest extends FunctionalTestCase
{
    public function testAGuestIsSentToSignInInsteadOfA404(): void
    {
        $response = $this->handleRequest('/admin/news/settings');

        // A page of the panel: its own sign-in screen.
        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/admin/login', $response->headers->get('Location'));
    }

    /**
     * The route exists for everybody now, which is the point of the change: whoever may not open
     * it is refused by the middleware rather than by the absence of a route.
     */
    public function testTheRouteIsRegisteredWhoeverIsAsking(): void
    {
        /** @var RouteCollection $routes */
        $routes = $this->container()->get(RouteCollection::class);

        self::assertNotNull($routes->get('news.admin.settings'));
        self::assertSame(
            'news.manage',
            $routes->get('news.admin.settings')->getDefault('_permission')
        );
    }

    public function testTheOneHoldingThePermissionIsLetIn(): void
    {
        $editor = FunctionalUserFactory::createWithPermissions([CorePermissions::ADMIN_ACCESS, NewsPermissions::MANAGE]);

        $response = $this->handleRequest('/admin/news/settings', cookies: $this->actingAs($editor));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    /**
     * The page belongs to the panel, and the panel asks admin.access of every page of it.
     */
    public function testThePermissionOfASectionDoesNotOpenThePanel(): void
    {
        $editor = FunctionalUserFactory::createWithPermissions([NewsPermissions::MANAGE]);

        $response = $this->handleRequest('/admin/news/settings', cookies: $this->actingAs($editor));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    /**
     * A signed-in visitor who does not hold it is refused rather than sent to sign in: there is
     * nothing to sign in as that would help.
     */
    public function testASignedInVisitorWithoutThePermissionIsRefused(): void
    {
        $visitor = FunctionalUserFactory::create();

        $response = $this->handleRequest('/admin/news/settings', cookies: $this->actingAs($visitor));

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    /**
     * A route that only asks for a session behaves the same way, without naming a permission.
     */
    public function testARouteRequiringOnlyASessionSendsAGuestToSignIn(): void
    {
        $response = $this->handleRequest('/forum/new-topic/1');

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame('/login', $response->headers->get('Location'));
    }
}
