<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\InterventionImageProcessor;
use Johncms\Modules\Admin\Application\UseCases\UpdateSiteLogoUseCase;
use Johncms\Modules\Admin\Domain\Enums\SiteLogoProblem;
use Johncms\Modules\Admin\Domain\Exceptions\SiteLogoException;
use Johncms\Modules\Admin\Infrastructure\Storage\SiteLogoStorage;
use Johncms\Storage\FlysystemStorage;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\AnimatedGif;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateSiteLogoUseCaseTest extends TestCase
{
    private FlysystemStorage $disk;

    private string $directory;

    protected function setUp(): void
    {
        $this->disk = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()), baseUrl: '/upload');
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'johncms-logo-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testTheUploadIsRedrawnSmallAndItsAddressKeptInTheSettings(): void
    {
        $repository = new FakeSystemConfigRepository(['copyright' => 'Our site']);

        $this->useCase($repository)->upload($this->picture(600, 600));

        $path = $repository->saved['site_logo'];
        self::assertMatchesRegularExpression('#^site/logo-[0-9a-f]{12}\.png$#', $path);
        self::assertSame('/upload/' . $path, $repository->saved['site_logo_url']);
        self::assertSame('Our site', $repository->saved['copyright']);

        $size = getimagesizefromstring($this->disk->read($path));
        self::assertSame([128, 128, 'image/png'], [$size[0], $size[1], $size['mime']]);
    }

    public function testAnAnimatedGifStaysAGifWithEveryFrame(): void
    {
        AnimatedGif::write($file = $this->directory . DIRECTORY_SEPARATOR . 'logo.gif', 400, 400, 4);
        $repository = new FakeSystemConfigRepository();

        $this->useCase($repository)->upload(new UploadedFileDTO('logo.gif', 'image/gif', filesize($file), $file, UPLOAD_ERR_OK));

        $path = $repository->saved['site_logo'];
        self::assertMatchesRegularExpression('#^site/logo-[0-9a-f]{12}\.gif$#', $path);
        self::assertSame('/upload/' . $path, $repository->saved['site_logo_url']);

        file_put_contents($stored = $this->directory . DIRECTORY_SEPARATOR . 'stored.gif', $this->disk->read($path));
        $size = getimagesize($stored);
        self::assertSame([128, 128, 'image/gif'], [$size[0], $size[1], $size['mime']]);
        self::assertSame(4, AnimatedGif::frames($stored));
    }

    public function testANewLogoTakesThePlaceOfThePreviousOne(): void
    {
        $this->disk->store('site/logo-old.png', 'old');
        $repository = new FakeSystemConfigRepository(['site_logo' => 'site/logo-old.png', 'site_logo_url' => '/upload/site/logo-old.png']);

        $this->useCase($repository)->upload($this->picture(64, 64));

        self::assertFalse($this->disk->exists('site/logo-old.png'));
        self::assertTrue($this->disk->exists($repository->saved['site_logo']));
    }

    public function testRemovingTheLogoBringsTheLetterBack(): void
    {
        $this->disk->store('site/logo-old.png', 'old');
        $repository = new FakeSystemConfigRepository(['site_logo' => 'site/logo-old.png', 'site_logo_url' => '/upload/site/logo-old.png']);

        $this->useCase($repository)->remove();

        self::assertSame('', $repository->saved['site_logo']);
        self::assertSame('', $repository->saved['site_logo_url']);
        self::assertFalse($this->disk->exists('site/logo-old.png'));
    }

    public function testAFileOutsideTheDirectoryOfTheLogoIsNeverDeleted(): void
    {
        $this->disk->store('users/avatar/1.png', 'avatar');
        $repository = new FakeSystemConfigRepository(['site_logo' => 'users/avatar/1.png']);

        $this->useCase($repository)->remove();

        self::assertTrue($this->disk->exists('users/avatar/1.png'));
    }

    public function testATextFileNamedAsAPictureIsRefused(): void
    {
        $file = $this->directory . DIRECTORY_SEPARATOR . 'logo.png';
        file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $repository = new FakeSystemConfigRepository();

        try {
            $this->useCase($repository)->upload(new UploadedFileDTO('logo.png', 'image/png', filesize($file), $file, UPLOAD_ERR_OK));
            self::fail('The file was taken for a picture.');
        } catch (SiteLogoException $exception) {
            self::assertSame(SiteLogoProblem::NotAPicture, $exception->problem);
        }

        self::assertSame([], $repository->saved);
        self::assertSame([], $this->disk->files('site'));
    }

    public function testAnUploadTheBrowserFailedToSendIsRefused(): void
    {
        $this->expectExceptionObject(new SiteLogoException(SiteLogoProblem::NotUploaded));

        $this->useCase(new FakeSystemConfigRepository())
            ->upload(new UploadedFileDTO('logo.png', 'image/png', 0, '', UPLOAD_ERR_PARTIAL));
    }

    private function useCase(FakeSystemConfigRepository $repository): UpdateSiteLogoUseCase
    {
        return new UpdateSiteLogoUseCase(
            $repository,
            new SiteLogoStorage($this->disk, new NullLogger()),
            new InterventionImageProcessor(),
        );
    }

    private function picture(int $width, int $height): UploadedFileDTO
    {
        $file = $this->directory . DIRECTORY_SEPARATOR . 'upload-' . $width . '.jpg';
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 160, 90));
        imagejpeg($image, $file);

        return new UploadedFileDTO('logo.jpg', 'image/jpeg', filesize($file), $file, UPLOAD_ERR_OK);
    }
}
