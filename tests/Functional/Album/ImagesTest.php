<?php

declare(strict_types=1);

namespace Tests\Functional\Album;

use Johncms\Modules\Album\Domain\Models\Album;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Storage\StorageRegistryInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

final class ImagesTest extends FunctionalTestCase
{
    public function testUploadsWriteDistinctFilesToThePrivateDisk(): void
    {
        $owner = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $cookies = $this->actingAs($owner);
        $disk = $this->container()->get(StorageRegistryInterface::class)->disk('albums');
        $path = ROOT_PATH . 'modules/johncms/album/demo/images/ahmetyuksek-lake-10359152_640.jpg';
        $written = [];

        try {
            for ($i = 0; $i < 2; $i++) {
                $upload = $this->handleRequest(
                    uri: '/album/' . $album . '/upload',
                    method: 'POST',
                    parameters: $this->withCsrfToken(['description' => 'Test photo']),
                    cookies: $cookies,
                    files: ['imagefile' => new UploadedFile($path, 'lake.jpg', 'image/jpeg', UPLOAD_ERR_OK, true)],
                );
                self::assertSame(303, $upload->getStatusCode());
                $photo = AlbumPhoto::query()->where('album_id', $album)->orderByDesc('id')->firstOrFail();
                $file = 'users/album/' . $owner->id . '/' . $photo->img_name;
                $written[] = $file;
                self::assertSame('/album/photo/' . $photo->id, $upload->headers->get('Location'));
                self::assertSame('albums', $photo->disk);
                self::assertSame('', $photo->tmb_name);
                self::assertSame(427, $photo->width);
                self::assertSame(640, $photo->height);
                self::assertTrue($disk->exists($file));
                self::assertSame('', $disk->url($file));
            }
            self::assertNotSame($written[0], $written[1]);
        } finally {
            foreach ($written as $file) {
                $disk->delete($file);
            }
        }
    }

    public function testImageRevalidationChecksAccessAndPreviewsDoNotCountAsVisits(): void
    {
        $owner = FunctionalUserFactory::create();
        $viewer = FunctionalUserFactory::create();
        $album = Fixture::insert('cms_album_cat', ['user_id' => $owner->id, 'access' => 4]);
        $name = 'test-album-' . bin2hex(random_bytes(12)) . '.jpg';
        $photo = Fixture::insert('cms_album_files', ['album_id' => $album, 'user_id' => $owner->id, 'img_name' => $name]);
        $disk = $this->container()->get(StorageRegistryInterface::class)->disk();
        $path = 'users/album/' . $owner->id . '/' . $name;
        $disk->storeFile($path, ROOT_PATH . 'modules/johncms/album/demo/images/ahmetyuksek-lake-10359152_640.jpg');

        try {
            $cookies = $this->actingAs($viewer);
            $url = '/album/photo/' . $photo . '/image/tile';
            $guest = $this->handleRequest($url);
            self::assertSame(404, $guest->getStatusCode());
            self::assertSame('', $guest->getContent());

            $image = $this->handleRequest($url, cookies: $cookies);
            self::assertInstanceOf(StreamedResponse::class, $image);
            self::assertSame(200, $image->getStatusCode());
            self::assertSame('image/jpeg', $image->headers->get('Content-Type'));
            self::assertTrue($image->headers->hasCacheControlDirective('private'));
            self::assertTrue($image->headers->hasCacheControlDirective('no-cache'));
            $tag = $image->getEtag();
            self::assertNotNull($tag);
            ob_start();
            try {
                $image->sendContent();
                $bytes = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $dimensions = getimagesizefromstring($bytes);
            self::assertIsArray($dimensions);
            self::assertSame([320, 240], array_slice($dimensions, 0, 2));

            $cached = $this->handleRequest($url, server: ['HTTP_IF_NONE_MATCH' => $tag], cookies: $cookies);
            self::assertSame(304, $cached->getStatusCode());
            self::assertSame(0, AlbumPhoto::query()->findOrFail($photo)->views);
            self::assertSame(0, AlbumPhoto::query()->findOrFail($photo)->downloads);

            $downloadUrl = '/album/photo/' . $photo . '/download';
            for ($i = 0; $i < 2; $i++) {
                $download = $this->handleRequest($downloadUrl, cookies: $cookies);
                self::assertInstanceOf(StreamedResponse::class, $download);
                self::assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition') ?? '');
                ob_start();
                try {
                    $download->sendContent();
                } finally {
                    ob_end_clean();
                }
            }
            self::assertSame(1, AlbumPhoto::query()->findOrFail($photo)->downloads);

            Album::query()->whereKey($album)->update(['access' => 1]);
            $denied = $this->handleRequest($url, server: ['HTTP_IF_NONE_MATCH' => $tag], cookies: $cookies);
            self::assertSame(403, $denied->getStatusCode());
            self::assertSame('', $denied->getContent());
        } finally {
            $disk->delete($path);
        }
    }
}
