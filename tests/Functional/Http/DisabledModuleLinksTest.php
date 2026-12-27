<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Dom\HTMLDocument;
use Johncms\Content\ContentContext;
use Johncms\Content\Html\HtmlFragment;
use Johncms\Mentions\MentionTransformer;
use Johncms\Modules\Collections\Application\Services\CollectionDeclarationsSynchronizer;
use Johncms\Modules\ModuleRegistry;
use Johncms\Modules\ModuleState;
use Johncms\Modules\ModuleStatus;
use Johncms\Users\User;
use ReflectionProperty;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/** The layouts lead to the pages of a module only while the module is switched on. */
final class DisabledModuleLinksTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(CollectionDeclarationsSynchronizer::class)->synchronize();
    }

    protected function tearDown(): void
    {
        $this->container()->get(ModuleRegistry::class)->forget();
        parent::tearDown();
    }

    public function testAccountMenuLosesTheProfileButKeepsTheRest(): void
    {
        $user = FunctionalUserFactory::create(['name' => 'Member']);
        self::assertNotNull($this->page('/forum/', $user)->querySelector('.site-topbar a[href^="/profile/"]'));

        $this->disable('johncms/profile');
        $page = $this->page('/forum/', $user);

        self::assertNull($page->querySelector('.site-topbar a[href^="/profile"]'));
        self::assertSame('Member', $page->querySelector('.site-topbar__account')?->getAttribute('aria-label'));
        self::assertNotNull($page->querySelector('[data-site-account] a[href="/notifications/"]'));
        self::assertNotNull($page->querySelector('[data-site-account] a[href="/logout"]'));
    }

    public function testSidebarsLoseTheOnlineLink(): void
    {
        $admin = FunctionalUserFactory::createSupervisor();
        self::assertNotNull($this->page('/forum/', $admin)->querySelector('.site-sidebar a[href="/online/"]'));
        self::assertNotNull($this->page('/admin/', $admin)->querySelector('.admin-sidebar a[href="/online/"]'));

        $this->disable('johncms/online');

        $page = $this->page('/forum/', $admin);
        self::assertNull($page->querySelector('.site-sidebar a[href="/online/"]'));
        self::assertNotNull($page->querySelector('.site-sidebar__foot--preferences .site-sidebar__preferences'));
        self::assertNull($this->page('/admin/', $admin)->querySelector('.admin-sidebar a[href="/online/"]'));
    }

    public function testMessagesDoNotLeadToTheProfiles(): void
    {
        $user = FunctionalUserFactory::create();
        $peer = FunctionalUserFactory::create(['name' => 'Peer']);
        self::assertNotNull($this->page('/mail/' . $peer->id, $user)->querySelector('.site-content a[href^="/profile/"]'));

        $this->disable('johncms/profile');

        foreach (['/mail/' . $peer->id, '/mail/files', '/mail/blocklist', '/logout'] as $uri) {
            $page = $this->page($uri, $user);
            self::assertNull($page->querySelector('a[href^="/profile"]'), $uri);
            self::assertNull($page->querySelector('[data-mentions-url]'), $uri);
        }
        self::assertStringContainsString(
            'Peer',
            (string) $this->page('/mail/' . $peer->id, $user)->querySelector('div.site-mail-head__peer')?->textContent
        );
    }

    public function testAlbumOwnerIsNamedWithoutALink(): void
    {
        $owner = FunctionalUserFactory::create(['name' => 'Owner']);
        $uri = '/album/user/' . $owner->id;
        self::assertNotNull($this->page($uri, $owner)->querySelector('.site-page-heading__subtitle a'));

        $this->disable('johncms/profile');
        $subtitle = $this->page($uri, $owner)->querySelector('.site-page-heading__subtitle');

        self::assertNull($subtitle?->querySelector('a'));
        self::assertStringContainsString('Owner', (string) $subtitle?->textContent);
    }

    public function testMentionsAreMarkedButNotLinked(): void
    {
        $this->page('/forum/', FunctionalUserFactory::create());
        self::assertStringContainsString('href="/profile/@admin"', $this->mention());

        $this->disable('johncms/profile');

        self::assertSame('<p><span class="site-mention">@admin</span></p>', $this->mention());
    }

    public function testNotificationsLeaveBothHeaders(): void
    {
        $admin = FunctionalUserFactory::createSupervisor();
        self::assertNotNull($this->page('/forum/', $admin)->querySelector('a[href="/notifications/"]'));
        self::assertNotNull($this->page('/admin/', $admin)->querySelector('a[href="/admin/notifications"]'));

        $this->disable('johncms/notifications');

        $page = $this->page('/forum/', $admin);
        self::assertNull($page->querySelector('a[href^="/notifications"], [data-site-notifications-panel]'));
        self::assertNotNull($page->querySelector('[data-site-account] a[href="/logout"]'));
        self::assertNull($this->page('/admin/', $admin)->querySelector('a[href^="/admin/notifications"], #admin-notifications'));
    }

    public function testRulesAndCataloguesOfTheHelpAreNotOffered(): void
    {
        $admin = FunctionalUserFactory::createSupervisor();
        $pages = ['/forum/', '/profile/' . $admin->id . '/edit', '/admin/emoticons'];
        // Without the menu: its items come from the module itself, loaded when the test booted.
        $links = '.site-main a[href^="/help/"], .admin-main a[href^="/help/"]';
        foreach ($pages as $uri) {
            self::assertNotNull($this->page($uri, $admin)->querySelector($links), $uri);
        }

        $this->disable('johncms/help');

        foreach ($pages as $uri) {
            self::assertNull($this->page($uri, $admin)->querySelector($links), $uri);
        }
    }

    private function mention(): string
    {
        $fragment = new HtmlFragment();
        $document = $fragment->parse('<p>@admin</p>');
        $this->container()->get(MentionTransformer::class)->transform($document, new ContentContext());

        return $fragment->serialize($document);
    }

    /** Switches a module off in the registry of this process only; tearDown() reads the state anew. */
    private function disable(string $key): void
    {
        $registry = $this->container()->get(ModuleRegistry::class);
        $states = array_map(
            static fn (ModuleState $state): ModuleState => $state->key !== $key ? $state : new ModuleState(
                key: $state->key,
                alias: $state->alias,
                name: $state->name,
                status: ModuleStatus::Disabled,
                version: $state->version,
                system: $state->system,
                manifest: $state->manifest,
            ),
            $registry->states()
        );
        (new ReflectionProperty(ModuleRegistry::class, 'states'))->setValue($registry, $states);
        self::assertArrayNotHasKey($key, $registry->enabled());
    }

    private function page(string $uri, User $user): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $this->actingAs($user));
        self::assertSame(200, $response->getStatusCode(), $uri);

        return HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
    }
}
