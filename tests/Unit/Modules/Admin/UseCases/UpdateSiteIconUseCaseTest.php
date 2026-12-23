<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Admin\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Image\InterventionImageProcessor;
use Johncms\Modules\Admin\Application\UseCases\UpdateSiteIconUseCase;
use Johncms\Modules\Admin\Domain\Enums\SiteIconProblem;
use Johncms\Modules\Admin\Domain\Exceptions\SiteIconException;
use Johncms\Modules\Admin\Infrastructure\Storage\SiteIconStorage;
use Johncms\Security\SvgSanitizer;
use Johncms\Storage\FlysystemStorage;
use Johncms\View\SiteIcon\SiteIconFile;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\FakeSystemConfigRepository;

final class UpdateSiteIconUseCaseTest extends TestCase
{
    private const string SVG = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><path d="M0 0h1"/></svg>';

    private const array EXISTING = [
        'copyright'         => 'Our site',
        'site_icon'         => ['path' => 'site/icon-aaa', 'urls' => ['icon-16' => '/upload/site/icon-aaa/icon-16.png']],
        'site_icon_svg'     => 'site/icon-bbb.svg',
        'site_icon_svg_url' => '/upload/site/icon-bbb.svg',
    ];

    private FlysystemStorage $disk;

    private string $directory;

    protected function setUp(): void
    {
        $this->disk = new FlysystemStorage(new Filesystem(new InMemoryFilesystemAdapter()), baseUrl: '/upload');
        $this->disk->store('site/icon-aaa/icon-16.png', 'old');
        $this->disk->store('site/icon-bbb.svg', 'old');
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'johncms-icon-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testOnePictureGivesEverySize(): void
    {
        $repository = new FakeSystemConfigRepository(['copyright' => 'Our site']);

        $this->useCase($repository)->upload($this->picture(600, 600), null);

        $icon = $repository->saved['site_icon'];
        self::assertSame('Our site', $repository->saved['copyright']);
        foreach (SiteIconFile::cases() as $file) {
            $path = $icon['path'] . '/' . $file->value . '.png';
            self::assertSame('/upload/' . $path, $icon['urls'][$file->value]);

            $size = getimagesizefromstring($this->disk->read($path));
            self::assertSame([$file->side(), $file->side(), 'image/png'], [$size[0], $size[1], $size['mime']]);
        }
    }

    public function testAMaskableIconKeepsAnEighthOfItEmptyOnEverySide(): void
    {
        $repository = new FakeSystemConfigRepository();

        $this->useCase($repository)->upload($this->picture(512, 512), null);

        $icon = imagecreatefromstring($this->disk->read($repository->saved['site_icon']['path'] . '/maskable-512.png'));
        self::assertNotFalse($icon);
        // The picture is black, the margin is white.
        self::assertSame(0xFFFFFF, imagecolorat($icon, 60, 256));
        self::assertSame(0x000000, imagecolorat($icon, 68, 256));
        self::assertSame(0x000000, imagecolorat($icon, 443, 256));
        self::assertSame(0xFFFFFF, imagecolorat($icon, 451, 256));
    }

    public function testANewPictureReplacesTheOldOneAndKeepsTheSvg(): void
    {
        $repository = new FakeSystemConfigRepository(self::EXISTING);

        $this->useCase($repository)->upload($this->picture(512, 512), null);

        self::assertFalse($this->disk->exists('site/icon-aaa/icon-16.png'));
        self::assertTrue($this->disk->exists('site/icon-bbb.svg'));
        self::assertSame('site/icon-bbb.svg', $repository->saved['site_icon_svg']);
    }

    public function testTheSvgIsStoredClean(): void
    {
        $repository = new FakeSystemConfigRepository(self::EXISTING);

        $this->useCase($repository)->upload(null, $this->svg());

        $path = $repository->saved['site_icon_svg'];
        self::assertMatchesRegularExpression('#^site/icon-[0-9a-f]{12}\.svg$#', $path);
        self::assertSame('/upload/' . $path, $repository->saved['site_icon_svg_url']);
        self::assertStringNotContainsString('script', $this->disk->read($path));
        self::assertFalse($this->disk->exists('site/icon-bbb.svg'));
        self::assertSame(self::EXISTING['site_icon'], $repository->saved['site_icon']);
    }

    public function testRemovingTheIconTakesTheSvgAway(): void
    {
        $repository = new FakeSystemConfigRepository(self::EXISTING);

        $this->useCase($repository)->remove();

        self::assertSame([], $repository->saved['site_icon']);
        self::assertSame('', $repository->saved['site_icon_svg_url']);
        self::assertFalse($this->disk->exists('site/icon-aaa/icon-16.png'));
        self::assertFalse($this->disk->exists('site/icon-bbb.svg'));
    }

    public function testTheSvgCanBeRemovedAlone(): void
    {
        $repository = new FakeSystemConfigRepository(self::EXISTING);

        $this->useCase($repository)->removeSvg();

        self::assertSame(self::EXISTING['site_icon'], $repository->saved['site_icon']);
        self::assertSame('', $repository->saved['site_icon_svg_url']);
        self::assertTrue($this->disk->exists('site/icon-aaa/icon-16.png'));
        self::assertFalse($this->disk->exists('site/icon-bbb.svg'));
    }

    public function testAPathTheIconDoesNotOwnIsNeverDeleted(): void
    {
        $this->disk->store('users/avatar/1.png', 'avatar');
        $repository = new FakeSystemConfigRepository(['site_icon' => ['path' => 'users'], 'site_icon_svg' => 'users/avatar/1.png']);

        $this->useCase($repository)->remove();

        self::assertTrue($this->disk->exists('users/avatar/1.png'));
    }

    public function testWhatIsRefusedChangesNothing(): void
    {
        $text = $this->file('icon.png', 'not a picture');
        $refused = [
            [SiteIconProblem::SvgWithoutPicture, [], null, $this->svg()],
            [SiteIconProblem::TooSmall, self::EXISTING, $this->picture(511, 600), null],
            [SiteIconProblem::NotAPicture, self::EXISTING, $text, null],
            // The picture is good, but it must not be stored when the SVG beside it is refused.
            [SiteIconProblem::NotSvg, self::EXISTING, $this->picture(512, 512), $text],
            [SiteIconProblem::NotUploaded, self::EXISTING, new UploadedFileDTO('icon.png', 'image/png', 0, '', UPLOAD_ERR_PARTIAL), null],
        ];

        foreach ($refused as [$problem, $existing, $picture, $svg]) {
            $repository = new FakeSystemConfigRepository($existing);
            try {
                $this->useCase($repository)->upload($picture, $svg);
                self::fail($problem->name);
            } catch (SiteIconException $exception) {
                self::assertSame($problem, $exception->problem);
            }

            self::assertSame([], $repository->saved);
            self::assertSame(['site/icon-aaa'], $this->disk->directories('site'));
            self::assertSame(['site/icon-bbb.svg'], $this->disk->files('site'));
        }
    }

    private function useCase(FakeSystemConfigRepository $repository): UpdateSiteIconUseCase
    {
        return new UpdateSiteIconUseCase(
            $repository,
            new SiteIconStorage($this->disk, new NullLogger()),
            new InterventionImageProcessor(),
            new SvgSanitizer(),
        );
    }

    private function svg(): UploadedFileDTO
    {
        return $this->file('icon.svg', self::SVG);
    }

    private function file(string $name, string $contents): UploadedFileDTO
    {
        file_put_contents($file = $this->directory . DIRECTORY_SEPARATOR . $name, $contents);

        return new UploadedFileDTO($name, 'application/octet-stream', strlen($contents), $file, UPLOAD_ERR_OK);
    }

    private function picture(int $width, int $height): UploadedFileDTO
    {
        $file = $this->directory . DIRECTORY_SEPARATOR . 'picture-' . $width . '.png';
        imagepng(imagecreatetruecolor($width, $height), $file);

        return new UploadedFileDTO('icon.png', 'image/png', (int) filesize($file), $file, UPLOAD_ERR_OK);
    }
}
