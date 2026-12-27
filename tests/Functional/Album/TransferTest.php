<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Cache\CacheInterface;
use Johncms\Comments\Application\CommentsService;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Database\TransactionManagerInterface;
use Johncms\EditorUploads\EditorUploads;
use Johncms\Files\FilePathLockInterface;
use Johncms\Http\UploadedFileDTO;
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\Album\Application\Exceptions\ImageUploadException;
use Johncms\Modules\Album\Application\Services\AlbumFileMigration;
use Johncms\Modules\Album\Application\Services\AlbumPhotoStorageInterface;
use Johncms\Modules\Album\Application\Services\RecentPublicPhotos;
use Johncms\Modules\Album\Application\UseCases\UploadPhotoUseCase;
use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Modules\Album\Domain\Repository\AlbumPhotoRepositoryInterface;
use Johncms\Modules\Album\Domain\Repository\AlbumRepositoryInterface;
use Johncms\Modules\Album\Infrastructure\Storage\AlbumPhotoStorage;
use Johncms\Storage\FlysystemStorage;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Johncms\Storage\StorageRegistryInterface;
use Johncms\System\Users\UserClean;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PDO;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class TransferTest extends FunctionalTestCase
{
    public function testTwoPassMigrationResumesAndKeepsTheLastAvailableImage(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $oldPhoto = fn (string $image, string $preview): int => Fixture::insert('cms_album_files', [
            'album_id' => $album,
            'user_id'  => $owner->id,
            'img_name' => $image,
            'tmb_name' => $preview,
        ]);
        $first = $oldPhoto('shared.jpg', 'shared-preview.jpg');
        $second = $oldPhoto('shared.jpg', 'shared-preview.jpg');
        $previewOnly = $oldPhoto('lost.jpg', 'last-preview.jpg');
        $sharedFallback = $oldPhoto('last-preview.jpg', '');
        $missing = $oldPhoto('missing.jpg', 'missing-preview.jpg');
        $switched = $oldPhoto('old.jpg', 'old-preview.jpg');
        AlbumPhoto::query()->whereKey($switched)->update(['disk' => 'albums', 'img_name' => $switched . '-old.jpg']);
        $stale = AlbumPhoto::query()->findOrFail($first);
        $legacy = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));
        $private = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));
        $repository = $this->container()->get(AlbumPhotoRepositoryInterface::class);
        $registry = $this->createStub(StorageRegistryInterface::class);
        $registry->method('defaultName')->willReturn('legacy');
        $storage = new AlbumPhotoStorage($legacy, $private, $registry, $repository);
        $root = 'users/album/' . $owner->id . '/';
        $example = ROOT_PATH . 'modules/johncms/album/demo/images/ahmetyuksek-lake-10359152_640.jpg';
        foreach (['shared.jpg', 'shared-preview.jpg', 'last-preview.jpg', 'old.jpg', 'old-preview.jpg', 'unreferenced.jpg'] as $name) {
            $legacy->storeFile($root . $name, $example);
        }
        $private->store($root . $first . '-shared.jpg', 'unfinished copy');
        $private->storeFile($root . $switched . '-old.jpg', $example);

        $migration = new AlbumFileMigration($repository, $storage, new NullLogger(), $this->container()->get(FilePathLockInterface::class));
        self::assertSame(['legacy' => 5, 'cleanup' => 1, 'hasFiles' => true], $migration->status());
        self::assertTrue($migration->isNeeded());
        $report = $migration->run();
        self::assertSame(4, $report['moved']);
        self::assertSame(1, $report['previews']);
        self::assertSame(1, $report['missing']);
        self::assertSame(0, $report['errors']);
        self::assertSame(5, $report['removed']);
        self::assertSame([$root . 'unreferenced.jpg'], $report['orphans']);
        self::assertSame([$root . 'unreferenced.jpg'], $legacy->files($root));
        foreach ([$first => 'shared.jpg', $second => 'shared.jpg', $previewOnly => 'lost.jpg', $sharedFallback => 'last-preview.jpg', $switched => 'old.jpg'] as $id => $old) {
            $photo = AlbumPhoto::query()->findOrFail($id);
            self::assertSame(AlbumPhotoStorageInterface::PRIVATE_DISK, $photo->disk);
            self::assertSame($id . '-' . $old, $photo->img_name);
            self::assertSame('', $photo->tmb_name);
            self::assertSame(filesize($example), $private->size($root . $photo->img_name));
        }
        self::assertSame(427, AlbumPhoto::query()->findOrFail($previewOnly)->width);
        self::assertNull(AlbumPhoto::query()->findOrFail($missing)->disk);
        self::assertSame(['legacy' => 1, 'cleanup' => 0, 'hasFiles' => false], $migration->status());
        self::assertFalse($migration->isNeeded(), 'A photo whose file is lost keeps nobody busy.');

        // A request that had loaded the old row before the switch can still read the image.
        $size = $storage->withPhotoSource(
            $stale,
            static fn (StorageInterface $disk, string $diskName, string $path): int => $disk->size($path)
        );
        self::assertSame(filesize($example), $size);
        $again = $migration->run(true);
        self::assertSame(0, $again['moved']);
        self::assertSame(0, $again['errors']);
        self::assertSame([], $legacy->files($root));
    }

    public function testADiskErrorLeavesTheRowInPlaceAndIsReported(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $id = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'img_name' => 'unreadable.jpg']);
        $storage = $this->createStub(AlbumPhotoStorageInterface::class);
        $storage->method('exists')->willThrowException(new StorageException('Disk unavailable'));
        $storage->method('legacyFiles')->willReturn([]);
        $migration = $this->migration($storage);

        $report = $migration->run();
        self::assertSame(1, $report['errors']);
        self::assertSame(0, $report['missing']);
        self::assertNull(AlbumPhoto::query()->findOrFail($id)->disk);

        $this->expectException(StorageException::class);
        $migration->status();
    }

    public function testDeletingAPhotoDuringTheCopyLeavesNoDestinationFile(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $id = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'img_name' => 'deleted.jpg']);
        $storage = $this->createMock(AlbumPhotoStorageInterface::class);
        $storage->method('exists')->willReturn(true);
        $storage->method('legacyFiles')->willReturn([]);
        $storage->method('copyFromLegacy')->willReturnCallback(static function () use ($id): array {
            AlbumPhoto::query()->whereKey($id)->delete();

            return [800, 600];
        });
        $storage->expects(self::once())
            ->method('delete')
            ->with($owner->id, $id . '-deleted.jpg', AlbumPhotoStorageInterface::PRIVATE_DISK);

        $report = $this->migration($storage)->run();
        self::assertSame(0, $report['moved']);
        self::assertSame(0, $report['errors']);
        self::assertFalse(AlbumPhoto::query()->whereKey($id)->exists());
    }

    public function testDeletingAnAccountRemovesFilesFromItsLegacyAndPrivateDisks(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id]);
        Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'img_name' => 'legacy.jpg']);
        Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'img_name' => 'private.jpg', 'disk' => 'albums']);
        $legacy = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));
        $private = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()));
        $directory = 'users/album/' . $owner->id;
        $legacy->store($directory . '/legacy.jpg', 'old photo');
        $private->store($directory . '/private.jpg', 'new photo');
        $registry = $this->createStub(StorageRegistryInterface::class);
        $registry->method('defaultName')->willReturn('legacy');
        $registry->method('disk')->willReturnMap([['legacy', $legacy], ['albums', $private]]);
        $transactions = $this->createMock(TransactionManagerInterface::class);
        $transactions->method('run')->willReturnCallback(static fn (callable $operation): mixed => $operation());
        $afterCommit = null;
        $transactions->expects(self::once())->method('afterCommit')->willReturnCallback(
            static function (callable $callback) use (&$afterCommit): void {
                $afterCommit = $callback;
            }
        );

        $clean = new UserClean(
            $this->container()->get(PDO::class),
            $this->container()->get(CommentsService::class),
            $this->container()->get(EditorUploads::class),
            $registry,
            $transactions,
            $this->container()->get(CacheInterface::class),
            new NullLogger(),
            $this->container()->get(ReactionsService::class),
        );
        $clean->removeAlbum($owner->id);
        $clean->removeUser($owner->id);

        self::assertFalse(AlbumPhoto::query()->where('user_id', $owner->id)->exists());
        self::assertTrue($legacy->exists($directory . '/legacy.jpg'));
        self::assertTrue($private->exists($directory . '/private.jpg'));
        self::assertNotNull($afterCommit);
        $afterCommit();
        self::assertFalse($legacy->exists($directory . '/legacy.jpg'));
        self::assertFalse($private->exists($directory . '/private.jpg'));
    }

    public function testAnUploadRemovesItsFileAfterAStorageOrDatabaseFailure(): void
    {
        $owner = FunctionalUserFactory::create();
        $albumId = Fixture::insert('cms_album_cat', ['user_id' => $owner->id]);
        $album = Album::query()->findOrFail($albumId);
        $example = ROOT_PATH . 'modules/johncms/album/demo/images/ahmetyuksek-lake-10359152_640.jpg';
        $file = new UploadedFileDTO('photo.jpg', 'image/jpeg', filesize($example), $example, UPLOAD_ERR_OK);

        foreach ([true, false] as $storageFails) {
            $storage = $this->createMock(AlbumPhotoStorageInterface::class);
            $path = '';
            $storage->expects(self::once())->method('store')->willReturnCallback(
                static function (int $owner, string $name, callable $write, string $disk) use (&$path, $storageFails): void {
                    $path = $name;
                    self::assertSame('albums', $disk);
                    if ($storageFails) {
                        throw new StorageException('Failed to finish writing a file.');
                    }
                }
            );
            $storage->expects(self::once())->method('delete')->willReturnCallback(
                static function (int $owner, string $name, string $disk) use (&$path): void {
                    self::assertNotSame('', $path);
                    self::assertSame($path, $name);
                    self::assertSame('albums', $disk);
                }
            );
            $photos = $this->createMock(AlbumPhotoRepositoryInterface::class);
            $photos->expects($storageFails ? self::never() : self::once())->method('create')
                ->willThrowException(new RuntimeException('Database write failed.'));
            $upload = new UploadPhotoUseCase(
                $this->container()->get(ImageProcessorInterface::class),
                $photos,
                $storage,
                $this->container()->get(RecentPublicPhotos::class),
                $this->container()->get(AlbumRepositoryInterface::class),
                $this->container()->get(TransactionManagerInterface::class),
                new NullLogger(),
            );

            try {
                $upload->execute($album, $file, '');
                self::fail('The failing upload returned a photo ID.');
            } catch (RuntimeException $failure) {
                self::assertSame($storageFails ? ImageUploadException::class : RuntimeException::class, $failure::class);
            }
        }
        self::assertFalse(AlbumPhoto::query()->where('album_id', $albumId)->exists());
    }

    private function migration(AlbumPhotoStorageInterface $storage): AlbumFileMigration
    {
        return new AlbumFileMigration(
            $this->container()->get(AlbumPhotoRepositoryInterface::class),
            $storage,
            new NullLogger(),
            $this->container()->get(FilePathLockInterface::class),
        );
    }
}
