<?php

declare(strict_types=1);

namespace Tests\Functional\Help;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Help\Application\Avatars\AvatarImportSources;
use Johncms\Modules\Help\Application\UseCases\ImportAvatarsUseCase;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\AvatarCatalogFixture;

/**
 * The catalogue is filled once: what the administrator deletes stays deleted.
 */
final class AvatarImportTest extends FunctionalTestCase
{
    private AvatarCatalogFixture $avatars;

    private string $folders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->avatars = new AvatarCatalogFixture($this->container());
        $this->folders = sys_get_temp_dir() . '/johncms-avatars-' . bin2hex(random_bytes(6));
        mkdir($this->folders);
    }

    protected function tearDown(): void
    {
        $this->avatars->cleanUp();
        (new Filesystem())->remove($this->folders);
        parent::tearDown();
    }

    public function testTheShippedSetsAreImported(): void
    {
        $this->import(null);

        $sets = $this->avatars->catalog->getVisibleSets();
        self::assertCount(7, $sets);
        self::assertSame([12, 12, 12, 12, 12, 12, 12], $sets->pluck('avatars_count')->all());
    }

    public function testADeletedSetDoesNotComeBackAndNothingIsImportedTwice(): void
    {
        $this->folder('mine', 'My set');
        $this->folder('other', 'Other set');
        $this->import($this->folders . '/none');
        $set = AvatarSet::query()->where('name', 'My set')->sole();
        $this->avatars->files->delete($this->avatars->catalog->getAvatars($set->id)->pluck('path')->all());
        $this->avatars->catalog->deleteSet($set->id);

        $this->import($this->folders . '/none');

        self::assertSame(['Other set'], $this->avatars->catalog->getSets()->pluck('name')->all());
    }

    public function testAFolderWithoutANameIsNamedAfterItselfAndABrokenPictureIsSkipped(): void
    {
        $this->folder('space', null);
        file_put_contents($this->folders . '/space/2.png', 'not a picture');

        $this->import($this->folders . '/none');

        $set = $this->avatars->catalog->getSets()->sole();
        self::assertSame('space', $set->name);
        self::assertSame(1, $set->avatars_count);
    }

    public function testAFolderWithNothingToTakeIsAskedAgain(): void
    {
        mkdir($this->folders . '/later');
        $this->import($this->folders . '/none');
        self::assertCount(0, $this->avatars->catalog->getSets());

        $this->picture($this->folders . '/later/1.png');
        $this->import($this->folders . '/none');

        self::assertCount(1, $this->avatars->catalog->getSets());
    }

    private function import(?string $shipped): void
    {
        (new ImportAvatarsUseCase(
            new AvatarImportSources($shipped, $this->folders),
            $this->avatars->catalog,
            $this->avatars->files,
            $this->container()->get(TransactionManagerInterface::class),
            new NullLogger(),
        ))->execute();
    }

    private function folder(string $folder, ?string $name): void
    {
        mkdir($this->folders . '/' . $folder);
        $this->picture($this->folders . '/' . $folder . '/1.png');
        if ($name !== null) {
            file_put_contents($this->folders . '/' . $folder . '/name.txt', $name . "\n");
        }
    }

    private function picture(string $path): void
    {
        imagepng(imagecreatetruecolor(100, 100), $path);
    }
}
