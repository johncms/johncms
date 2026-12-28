<?php

declare(strict_types=1);

namespace Tests\Functional\Smilies;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Application\SmileyImportSources;
use Johncms\Smilies\Application\UseCases\ImportSmiliesUseCase;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmileyFolders;
use Johncms\Smilies\SmiliesMap;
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->smilies = new SmileyFixture($this->container());
        $this->root = sys_get_temp_dir() . '/johncms-smilies-' . bin2hex(random_bytes(6));
        mkdir($this->root);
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

    private function import(): void
    {
        $container = $this->container();
        (new ImportSmiliesUseCase(
            new SmileyImportSources(new SmileyFolders($this->root), $container->get(MessageTranslations::class), $container->get(LocalizedText::class)),
            $this->smilies->repository,
            $this->smilies->files,
            $container->get(SmiliesMap::class),
            $container->get(TransactionManagerInterface::class),
            new NullLogger(),
        ))->execute();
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
