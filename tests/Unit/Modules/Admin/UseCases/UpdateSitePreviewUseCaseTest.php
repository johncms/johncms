<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\InterventionImageProcessor;
use Johncms\Modules\Admin\Application\UseCases\UpdateSitePreviewUseCase;
use Johncms\Modules\Admin\Domain\Enums\SitePreviewProblem;
use Johncms\Modules\Admin\Domain\Exceptions\SitePreviewException;
use Johncms\Modules\Admin\Infrastructure\Storage\SiteLogoStorage;
use Johncms\Storage\FlysystemStorage;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateSitePreviewUseCaseTest extends TestCase
{
    private FlysystemStorage $disk;

    private string $file;

    protected function setUp(): void
    {
        $this->disk = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()), baseUrl: '/upload');
        $this->file = (string) tempnam(sys_get_temp_dir(), 'preview');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testTheUploadIsCroppedToThePreviewAndTakesThePlaceOfThePreviousOne(): void
    {
        $this->disk->store('site/preview-old.jpg', 'old');
        $repository = new FakeSystemConfigRepository(['copyright' => 'Our site', 'og_image' => '/upload/site/preview-old.jpg', 'og_image_path' => 'site/preview-old.jpg']);

        $this->useCase($repository)->upload($this->picture(1600, 1600));

        $path = $repository->saved['og_image_path'];
        self::assertMatchesRegularExpression('#^site/preview-[0-9a-f]{12}\.jpg$#', $path);
        self::assertSame('/upload/' . $path, $repository->saved['og_image']);
        self::assertSame('Our site', $repository->saved['copyright']);
        self::assertFalse($this->disk->exists('site/preview-old.jpg'));

        $size = getimagesizefromstring($this->disk->read($path));
        self::assertSame([1200, 630, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
    }

    public function testWhatIsTransparentTurnsWhite(): void
    {
        $repository = new FakeSystemConfigRepository();

        $this->useCase($repository)->upload($this->picture(1200, 630, transparent: true));

        $image = imagecreatefromstring($this->disk->read($repository->saved['og_image_path']));
        self::assertNotFalse($image);
        self::assertSame(0xFFFFFF, imagecolorat($image, 600, 300));
    }

    public function testRemovingLeavesAPictureSetByHandAlone(): void
    {
        $this->disk->store('users/1.jpg', 'by hand');
        $repository = new FakeSystemConfigRepository(['og_image' => '/upload/users/1.jpg']);

        $this->useCase($repository)->remove();

        self::assertSame('', $repository->saved['og_image']);
        self::assertTrue($this->disk->exists('users/1.jpg'));
    }

    public function testWhatIsRefusedChangesNothing(): void
    {
        $repository = new FakeSystemConfigRepository();

        foreach ([[599, 600], [600, 314]] as [$width, $height]) {
            $this->assertRefused(SitePreviewProblem::TooSmall, $repository, $this->picture($width, $height));
        }

        file_put_contents($this->file, 'text');
        $this->assertRefused(SitePreviewProblem::NotAPicture, $repository, new UploadedFileDTO('a.png', 'image/png', 4, $this->file, UPLOAD_ERR_OK));
        $this->assertRefused(SitePreviewProblem::NotUploaded, $repository, new UploadedFileDTO('a.png', 'image/png', 0, '', UPLOAD_ERR_PARTIAL));
    }

    private function assertRefused(SitePreviewProblem $problem, FakeSystemConfigRepository $repository, UploadedFileDTO $upload): void
    {
        try {
            $this->useCase($repository)->upload($upload);
            self::fail($problem->name);
        } catch (SitePreviewException $exception) {
            self::assertSame($problem, $exception->problem);
        }

        self::assertSame([], $repository->saved);
        self::assertSame([], $this->disk->files('site'));
    }

    private function useCase(FakeSystemConfigRepository $repository): UpdateSitePreviewUseCase
    {
        return new UpdateSitePreviewUseCase($repository, new SiteLogoStorage($this->disk, new NullLogger()), new InterventionImageProcessor());
    }

    private function picture(int $width, int $height, bool $transparent = false): UploadedFileDTO
    {
        $image = imagecreatetruecolor($width, $height);
        if ($transparent) {
            imagesavealpha($image, true);
            imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        }
        imagepng($image, $this->file);
        clearstatcache();

        return new UploadedFileDTO('preview.png', 'image/png', (int) filesize($this->file), $this->file, UPLOAD_ERR_OK);
    }
}
