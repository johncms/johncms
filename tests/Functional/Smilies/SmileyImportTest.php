<?php

declare(strict_types=1);

namespace Tests\Functional\Smilies;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Application\SmileyImportSources;
use Johncms\Smilies\Application\UseCases\ImportSmiliesUseCase;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\ShippedSmilies;
use Johncms\Smilies\SmileyFolders;
use Johncms\Smilies\SmiliesMap;
use Johncms\Smilies\SmiliesRenderer;
use Johncms\System\i18n\LocalizedText;
use Johncms\System\i18n\MessageTranslations;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\SmileyFixture;

/** The folders are imported once, and every code keeps the picture it drew before. */
final class SmileyImportTest extends FunctionalTestCase
{
    private SmileyFixture $smilies;

    private string $root;

    private string $shipped;

    protected function setUp(): void
    {
        parent::setUp();
        $this->smilies = new SmileyFixture($this->container());
        $this->root = sys_get_temp_dir() . '/johncms-smilies-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        $this->shipped = $this->root . '/shipped';
        $this->ship([]);
    }

    protected function tearDown(): void
    {
        $this->smilies->cleanUp();
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    public function testTheFoldersBecomeSetsInTheOrderOfTheEditor(): void
    {
        $this->picture('admin', 'ban');
        $this->picture('user/zoo', 'zebra');
        $this->picture('user/animals', 'kot');
        $this->picture('simply', 'D');
        file_put_contents($this->root . '/user/animals/broken.gif', 'not a picture');

        $this->import();

        // The categories go by the names shown on the site: Zoo, Животные.
        $sets = $this->smilies->repository->getSetsWithSmilies()->values();
        self::assertSame([':D', ':zebra:', ':kot:', ':ban:'], $sets->map(static fn (SmileySet $set): string => $set->smilies->sole()->mainCode())->all());
        self::assertSame([false, false, false, true], $sets->map(static fn (SmileySet $set): bool => $set->staff)->all());
        self::assertSame(['Animals', 'Животные'], [$sets[2]->names['en'] ?? null, $sets[2]->names['ru'] ?? null]);
        self::assertSame([(string) config('johncms.lng') => 'Zoo'], $sets[1]->names);
    }

    public function testACodeOfSeveralFoldersStaysWithThePictureItDrew(): void
    {
        $this->picture('user/animals', 'kisa', 10);
        $this->picture('user/animals', 'kisa2', 20);
        $this->picture('user/mine', 'kisa', 30);
        $this->picture('admin', 'kisa', 40);

        $this->import();

        $widths = [];
        foreach (Smiley::query()->with('codes')->get()->sortBy('id') as $smiley) {
            $widths[$smiley->mainCode()] = getimagesize(UPLOAD_PATH . $smiley->path)[0] ?? 0;
        }
        // In the order of the names of the files within a set.
        self::assertSame([':kisa:' => 30, ':kisa3:' => 10, ':kisa2:' => 20, ':kisa4:' => 40], $widths);
    }

    public function testTheCodesAreCheckedAgainstTheDatabaseAndNotTheKeptMap(): void
    {
        $this->smilies->set('Gone', [':kot:']);
        self::assertArrayHasKey(':kot:', $this->container()->get(SmiliesMap::class)->get()['usr']);
        $this->smilies->repository->deleteSmilies([$this->smilies->smiley(':kot:')->id]);
        $this->picture('user/animals', 'kot');

        $this->import();

        self::assertSame(1, Smiley::query()->count());
        self::assertSame(':kot:', Smiley::query()->sole()->mainCode());
    }

    public function testADeletedSetDoesNotComeBackAndAnEmptyFolderIsAskedAgain(): void
    {
        $this->picture('user/animals', 'kot');
        mkdir($this->root . '/user/later');
        $this->import();
        $set = $this->smilies->repository->getSets()->sole();
        $this->smilies->cleanUp();
        $this->smilies->repository->deleteSet($set->id);

        $this->picture('user/later', 'pes');
        $this->import();

        self::assertSame(['Later'], $this->smilies->repository->getSets()->map(fn (SmileySet $set): string => $this->container()->get(LocalizedText::class)->pick($set->names))->all());
    }

    public function testTheShippedSmiliesTakeOverTheFormerCodes(): void
    {
        $this->ship(['animals' => ['cat' => [':kisa:', ':kot:'], 'dog' => []]]);
        // The site drew :kot: and :dog: with pictures of its own.
        $this->picture('user/mine', 'kot', 30);
        $this->picture('user/mine', 'dog', 40);

        $this->import();

        $cat = $this->smilies->smiley(':cat:');
        self::assertSame([':kisa:'], $cat->otherCodes());
        self::assertNotNull($cat->still);
        self::assertFileExists(UPLOAD_PATH . $cat->still);
        self::assertSame(30, getimagesize(UPLOAD_PATH . $this->smilies->smiley(':kot:')->path)[0] ?? 0);
        self::assertSame(40, getimagesize(UPLOAD_PATH . $this->smilies->smiley(':dog:')->path)[0] ?? 0);
        self::assertNotNull($this->smilies->smiley(':dog2:')->still);

        $html = (new SmiliesRenderer($this->container()->get(SmiliesMap::class)))->render(':kisa: :kot:');
        self::assertSame(1, substr_count($html, 'smiley--emoji'));
        // From the root of the site: a browser blocks an http address inside <picture> on an https page.
        self::assertStringContainsString('srcset="' . $this->smilies->files->url($cat->still) . '"', $html);
        self::assertStringContainsString('smiley--emoji" src="' . $this->smilies->files->url($cat->path) . '"', $html);
    }

    public function testAFormerPictureGivesWayOrStaysForTheTextsAlone(): void
    {
        $this->picture('user/animals', 'kot', 11);
        $this->picture('user/misc', 'banan', 12);
        $this->ship(
            ['animals' => ['cat' => [':kot:']]],
            replaced: [(string) sha1_file($this->root . '/user/animals/kot.gif')],
            retired: [(string) sha1_file($this->root . '/user/misc/banan.gif')],
        );

        $this->import();

        self::assertSame(2, Smiley::query()->count());
        self::assertSame(':cat:', $this->smilies->smiley(':kot:')->mainCode());
        $retired = $this->smilies->smiley(':banan:');
        self::assertFalse($this->smilies->repository->findSet($retired->set_id)?->active);
        self::assertArrayHasKey(':banan:', $this->container()->get(SmiliesMap::class)->get()['usr']);
    }

    private function import(): void
    {
        $container = $this->container();
        (new ImportSmiliesUseCase(
            new SmileyImportSources(new SmileyFolders($this->root), new ShippedSmilies($this->shipped), $container->get(MessageTranslations::class), $container->get(LocalizedText::class)),
            $this->smilies->repository,
            $this->smilies->files,
            $container->get(SmiliesMap::class),
            $container->get(TransactionManagerInterface::class),
            new NullLogger(),
        ))->execute();
    }

    /**
     * @param array<string, array<string, list<string>>> $sets
     * @param list<string>                                $replaced
     * @param list<string>                                $retired
     */
    private function ship(array $sets, array $replaced = [], array $retired = []): void
    {
        foreach ($sets as $folder => $smilies) {
            mkdir($this->shipped . '/' . $folder . '/still', 0777, true);
            foreach (array_keys($smilies) as $name) {
                foreach (['/', '/still/'] as $directory) {
                    imagewebp(imagecreatetruecolor(72, 72), $this->shipped . '/' . $folder . $directory . $name . '.webp');
                }
            }
        }
        (new Filesystem())->dumpFile(
            $this->shipped . '/smilies.php',
            '<?php return ' . var_export(['sets' => $sets, 'replaced' => $replaced, 'retired' => $retired], true) . ';',
        );
    }

    /** @param int<1, max> $width */
    private function picture(string $folder, string $name, int $width = 10): void
    {
        $directory = $this->root . '/' . $folder;
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        imagegif(imagecreatetruecolor($width, 10), $directory . '/' . $name . '.gif');
    }
}
