<?php

declare(strict_types=1);

namespace Tests\Functional\Http;

use Johncms\Http\Session;
use Johncms\Modules\Admin\Application\Controllers\System\EmoticonsController;
use Johncms\Modules\Admin\Application\UseCases\GetSmileyFoldersUseCase;
use Johncms\Modules\Admin\Application\UseCases\RebuildSmiliesCacheUseCase;
use Johncms\NavChain;
use Johncms\Smilies\SmileyFolders;
use Johncms\Smilies\SmiliesMap;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;

final class EmoticonsPageTest extends FunctionalTestCase
{
    public function testTheFoldersOfTheSmiliesAreShownWithTheirPictures(): void
    {
        $response = $this->handleRequest('/admin/emoticons', cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()));
        $content = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<code class="text-body">simply</code>', $content);
        self::assertStringContainsString('<code class="text-body">admin</code>', $content);
        self::assertMatchesRegularExpression('#<code class="text-body">user/[a-z_]+</code>#', $content);
        self::assertStringContainsString('src="/assets/emoticons/simply/', $content);
        self::assertStringContainsString('href="/help/smilies"', $content);
    }

    /**
     * The controller is given a cache of its own: the one of the site is shared by the parallel
     * workers, and any of them that draws a smiley would build the outdated list first.
     */
    public function testOpeningThePageBuildsAnOutdatedList(): void
    {
        $directory = sys_get_temp_dir() . '/emoticons-page-' . bin2hex(random_bytes(4)) . '/';
        $cache = $directory . SmiliesMap::CACHE_FILE;
        mkdir($directory);

        try {
            // A cache older than every folder: as if a picture was put in after it was built.
            file_put_contents($cache, serialize(['format' => 0]));
            touch($cache, 1);
            clearstatcache();

            $controller = new EmoticonsController(
                $this->container()->get(NavChain::class),
                new RebuildSmiliesCacheUseCase(new SmiliesMap(new SmileyFolders(), $directory)),
                $this->container()->get(Session::class),
                new GetSmileyFoldersUseCase(new SmileyFolders()),
            );

            $view = $controller->index();
            clearstatcache();

            self::assertSame('', $view->data['error_message']);
            self::assertNotSame('', $view->data['success_message']);
            self::assertGreaterThan(1, (int) filemtime($cache));

            // The list is fresh now, so opening the page again builds nothing.
            self::assertSame('', $controller->index()->data['success_message']);
        } finally {
            @unlink($cache);
            @rmdir($directory);
        }
    }
}
