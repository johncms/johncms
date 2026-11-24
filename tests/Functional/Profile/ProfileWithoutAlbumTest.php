<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Modules\ModuleRegistryFactory;
use Johncms\Modules\ModuleStateRecord;
use Johncms\Modules\ModuleStateStore;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileWithoutAlbumTest extends FunctionalTestCase
{
    private string $stateFile;

    protected function setUp(): void
    {
        // A second bootstrap must keep its schema separate from the parent test process.
        putenv('TEST_DATABASE_URL');
        $path = tempnam(sys_get_temp_dir(), 'johncms-profile-modules-');
        self::assertNotFalse($path);
        $this->stateFile = $path;

        $state = new ModuleStateStore($this->stateFile);
        $state->save(['johncms/album' => new ModuleStateRecord(key: 'johncms/album', alias: 'album', enabled: false)]);
        ModuleRegistryFactory::useState($state);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        unlink($this->stateFile);
    }

    public function testProfileAndAccountOpenWithoutTheAlbumModule(): void
    {
        self::assertArrayNotHasKey('johncms/album', ModuleRegistryFactory::registry()->enabled());

        $owner = FunctionalUserFactory::create();
        $cookies = $this->actingAs($owner);
        foreach (['/profile/' . $owner->id, '/profile/account'] as $url) {
            $response = $this->handleRequest($url, cookies: $cookies);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringNotContainsString('/album/user/' . $owner->id, (string) $response->getContent());
        }
    }
}
