<?php

declare(strict_types=1);

namespace Tests\Functional\Online;

use Johncms\Http\Kernel;
use Johncms\Http\Request;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

/**
 * "Who is online" follows the pages a member opens, not the requests the scripts of a page send:
 * a look-up in the background leaves the member as they were, an action there keeps them online
 * on the page they are on.
 */
final class BackgroundRequestsTest extends FunctionalTestCase
{
    private const int LONG_AGO = 600;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = FunctionalUserFactory::create([
            'lastdate' => time() - self::LONG_AGO,
            'sestime'  => time() - self::LONG_AGO,
            'place'    => '/news',
            'movings'  => 3,
        ]);
    }

    public function testOpeningAPageMovesTheMemberThere(): void
    {
        $this->visit('/online', 'GET', ['HTTP_SEC_FETCH_DEST' => 'document']);

        self::assertSame('/online', $this->fresh()->place);
        self::assertGreaterThan(time() - 60, $this->fresh()->lastdate);
    }

    public function testALookUpInTheBackgroundLeavesTheMemberAlone(): void
    {
        $this->visit('/reactions', 'GET', ['HTTP_SEC_FETCH_DEST' => 'empty']);
        $this->visit('/reactions', 'GET', ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        $member = $this->fresh();
        self::assertSame('/news', $member->place);
        self::assertLessThan(time() - 60, $member->lastdate);
    }

    public function testAnActionInTheBackgroundKeepsTheMemberOnlineWhereTheyAre(): void
    {
        $this->visit('/reactions/forum/1', 'POST', ['HTTP_SEC_FETCH_DEST' => 'empty']);

        $member = $this->fresh();
        self::assertSame('/news', $member->place);
        self::assertSame(3, (int) $member->movings);
        self::assertGreaterThan(time() - 60, $member->lastdate);
        self::assertGreaterThan(time() - 60, $member->sestime, 'The session that was over starts again.');
    }

    /** The chat polls on its own while it is open: a poll the reader did nothing in is no activity. */
    public function testAnIdlePollOfTheChatKeepsNobodyOnline(): void
    {
        $this->visit('/mail/updates', 'POST', ['HTTP_SEC_FETCH_DEST' => 'empty'], $this->withCsrfToken(['idle' => '1']));
        self::assertLessThan(time() - 60, $this->fresh()->lastdate);

        $this->visit('/mail/updates', 'POST', ['HTTP_SEC_FETCH_DEST' => 'empty'], $this->withCsrfToken());
        self::assertGreaterThan(time() - 60, $this->fresh()->lastdate);
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $parameters
     */
    private function visit(string $uri, string $method, array $server, array $parameters = []): void
    {
        $request = Request::create($uri, $method, $parameters, $this->actingAs($this->member), [], $server);
        $_SERVER['REQUEST_URI'] = $request->getRequestUri();
        $_GET = $request->query->all();

        $kernel = $this->container()->get(Kernel::class);
        $kernel->terminate($request, $kernel->handle($request));
    }

    private function fresh(): User
    {
        return User::query()->findOrFail($this->member->id);
    }
}
