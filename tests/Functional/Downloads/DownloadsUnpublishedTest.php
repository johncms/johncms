<?php

declare(strict_types=1);

namespace Tests\Functional\Downloads;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Modules\Downloads\Application\Comments\DownloadsCommentSubject;
use Johncms\Modules\Downloads\Application\Sitemap\DownloadsUrlsProvider;
use Johncms\Modules\Downloads\Application\UseCases\DeleteFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\RecountCategoriesUseCase;
use Johncms\Modules\Downloads\Domain\Enums\DownloadTopSort;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * A file the visitors must not see, whether it waits for a moderator or was hidden by one: every
 * place that shows or gives out files leaves it out.
 */
final class DownloadsUnpublishedTest extends FunctionalTestCase
{
    private string $directory;
    private int $section;

    protected function setUp(): void
    {
        parent::setUp();
        // The screenshots live in the folders of the site under the id of the file.
        Fixture::startIdsAtRandom('download__files');

        $this->directory = sys_get_temp_dir() . '/johncms-functional-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $this->section = Fixture::insert('download__category', ['name' => 'shelf', 'slug' => 'shelf', 'dir' => $this->directory, 'rus_name' => 'A shelf', 'total' => 3, 'sort' => 1]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);

        parent::tearDown();
    }

    /** @return iterable<string, array{array<string, int>}> */
    public static function states(): iterable
    {
        yield 'waiting for a moderator' => [['type' => 3, 'active' => 1]];
        yield 'hidden by a moderator' => [['type' => 2, 'active' => 0]];
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testTheListingsAndTheCountersLeaveTheFileOut(array $state): void
    {
        $user = FunctionalUserFactory::create();
        $file = $this->file($state, $user->id);
        Fixture::insert('download__bookmark', ['file_id' => $file, 'user_id' => $user->id]);

        foreach (['/downloads/', '/downloads/shelf/'] as $url) {
            $page = $this->handleRequest($url);
            self::assertSame(Response::HTTP_OK, $page->getStatusCode(), $url);
            self::assertStringNotContainsString('Secret file', (string) $page->getContent(), $url);
        }

        $files = di(DownloadFileRepositoryInterface::class);
        self::assertSame(0, $files->countNewFiles());
        self::assertCount(0, $files->getNewFiles(10, 0));
        self::assertCount(0, $files->getTopFiles(DownloadTopSort::cases()[0], 10));
        self::assertSame(0, $files->countSearchFiles('Secret', false));
        self::assertCount(0, $files->getSearchFiles('Secret', false, 10, 0));
        self::assertSame(0, $files->countTopUsers());
        self::assertCount(0, $files->getTopUsers(10, 0));
        self::assertSame(0, $files->countUserFiles($user->id));
        self::assertCount(0, $files->getUserFiles($user->id, 10, 0));
        self::assertSame(0, $files->countFavorites($user->id));
        self::assertCount(0, $files->getFavorites($user->id, 10, 0));
        self::assertSame([0], $files->countAddedByDay(time() - 3600, 1));

        di(RecountCategoriesUseCase::class)->execute();
        self::assertSame(0, DownloadCategory::query()->whereKey($this->section)->value('total'));

        $addresses = '';
        foreach (di(DownloadsUrlsProvider::class)->getEntries('https://example.com') as $entry) {
            $addresses .= $entry->loc . "\n";
        }
        self::assertStringContainsString('/downloads/shelf/', $addresses);
        self::assertStringNotContainsString('secret-file', $addresses);
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testOnlyAModeratorOpensAndDownloadsTheFile(array $state): void
    {
        $reader = FunctionalUserFactory::create();
        $moderator = FunctionalUserFactory::createSupervisor();
        $file = $this->file($state);
        $page = '/downloads/shelf/secret-file-' . $file . '/';
        $refused = $state['active'] === 1 ? Response::HTTP_FORBIDDEN : Response::HTTP_NOT_FOUND;

        $urls = [
            $page                               => [$refused, Response::HTTP_OK],
            '/downloads/load/' . $file . '/'    => [Response::HTTP_NOT_FOUND, Response::HTTP_FOUND],
            '/downloads/preview/' . $file . '/' => [Response::HTTP_NOT_FOUND, null],
        ];
        foreach ($urls as $url => [$forReader, $forModerator]) {
            self::assertSame($forReader, $this->handleRequest($url)->getStatusCode(), $url);
            self::assertSame($forReader, $this->handleRequest($url, cookies: $this->actingAs($reader))->getStatusCode(), $url);
            if ($forModerator !== null) {
                self::assertSame($forModerator, $this->handleRequest($url, cookies: $this->actingAs($moderator))->getStatusCode(), $url);
            }
        }

        $this->postForm($page, ['action' => 'plus'], $reader);
        $this->postForm($page, ['action' => 'addBookmark'], $reader);
        self::assertSame('0|0', DownloadFile::query()->whereKey($file)->value('rate'));
        self::assertSame(0, Capsule::table('download__bookmark')->count());

        $this->actingAs($reader);
        self::assertSame([$file], di(DownloadFileRepositoryInterface::class)->getUnpublishedIds(), 'Its comments are kept out of the feeds by this.');
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testItsPicturesAreGivenToAModeratorAlone(array $state): void
    {
        $file = $this->file($state);
        $screens = UPLOAD_PATH . 'downloads/screen/' . $file;
        mkdir($screens, 0777, true);
        $image = imagecreatetruecolor(4, 4);
        imagepng($image, $screens . '/shot.png');
        $url = '/downloads/preview/' . $file . '/shot.png';

        try {
            self::assertSame(Response::HTTP_NOT_FOUND, $this->handleRequest($url)->getStatusCode());
            self::assertSame(Response::HTTP_OK, $this->handleRequest($url, cookies: $this->actingAs(FunctionalUserFactory::createSupervisor()))->getStatusCode());

            DownloadFile::query()->whereKey($file)->update(DownloadFile::PUBLISHED);
            self::assertSame(Response::HTTP_OK, $this->handleRequest($url)->getStatusCode());
        } finally {
            unlink($screens . '/shot.png');
            rmdir($screens);
        }
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testItsDiscussionIsClosedToTheVisitors(array $state): void
    {
        $file = $this->file($state);
        $this->handleRequest('/downloads/');

        $subjects = di(DownloadsCommentSubject::class);
        self::assertNull($subjects->find($file));
        self::assertSame([$file], $subjects->hiddenIds());

        DownloadFile::query()->whereKey($file)->update(DownloadFile::PUBLISHED);
        self::assertNotNull($subjects->find($file));
        self::assertSame([], $subjects->hiddenIds());
    }

    /** @param array<string, int> $state */
    #[DataProvider('states')]
    public function testDeletingItLeavesTheCounterOfTheSection(array $state): void
    {
        $file = $this->file($state);

        di(DeleteFileUseCase::class)->execute($file);

        self::assertFalse(DownloadFile::query()->whereKey($file)->exists());
        self::assertSame(3, DownloadCategory::query()->whereKey($this->section)->value('total'), 'It was never counted.');
    }

    /** @param array<string, int> $state */
    private function file(array $state, int $author = 0): int
    {
        file_put_contents($this->directory . '/secret.zip', 'a download');

        return Fixture::insert('download__files', $state + [
            'refid'    => $this->section,
            'name'     => 'secret.zip',
            'dir'      => $this->directory,
            'rus_name' => 'Secret file',
            'slug'     => 'secret-file',
            'rate'     => '0|0',
            'user_id'  => $author,
            'time'     => time(),
        ]);
    }
}
