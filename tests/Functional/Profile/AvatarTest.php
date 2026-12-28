<?php

declare(strict_types=1);

namespace Tests\Functional\Profile;

use Johncms\Users\User;
use Johncms\Users\UserImages;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\AvatarCatalogFixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The avatar of a user, uploaded or chosen in the catalog: a square WebP picture either way.
 *
 * The disk is the one of the site and avatars are named after the id of their user, so the user
 * here has an id no account of the site comes near.
 */
final class AvatarTest extends FunctionalTestCase
{
    private const int USER_ID = 2_000_000_011;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        $this->container()->get(UserImages::class)->deleteAvatar(self::USER_ID);
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        $this->temporaryFiles = [];

        parent::tearDown();
    }

    public function testTheDialogGetsTheAddressOfTheAvatarItSent(): void
    {
        $user = $this->user();

        $response = $this->upload($user, $this->picture(900, 600), true);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
        $answer = json_decode((string) $response->getContent(), true);
        self::assertStringContainsString('/users/avatar/' . self::USER_ID . '.webp?v=', $answer['url']);
        self::assertSame([400, 400, IMAGETYPE_WEBP], $this->stored());
    }

    public function testWithoutTheScriptTheFormLeadsBackToTheProfile(): void
    {
        $user = $this->user();

        $response = $this->upload($user, $this->picture(200, 300), false);

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertSame([200, 200, IMAGETYPE_WEBP], $this->stored(), 'A small picture is cropped and not enlarged.');
    }

    public function testAFileThatIsNoPictureIsRefused(): void
    {
        $path = $this->temporaryFile();
        file_put_contents($path, 'not a picture');

        $response = $this->upload($this->user(), $path, true);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertNotSame('', json_decode((string) $response->getContent(), true)['message']);
        self::assertFalse($this->container()->get(UserImages::class)->hasAvatar(self::USER_ID));
    }

    public function testNobodyElseUploadsTheAvatar(): void
    {
        $this->user();

        $response = $this->upload(FunctionalUserFactory::create(), $this->picture(100, 100), true);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertFalse($this->container()->get(UserImages::class)->hasAvatar(self::USER_ID));
    }

    public function testAnAvatarOfTheCatalogReplacesTheUploadedOne(): void
    {
        $user = $this->user();
        $this->upload($user, $this->picture(200, 200), true);

        $catalogue = new AvatarCatalogFixture($this->container());
        $set = $catalogue->set('Cats', 1);
        $avatar = $catalogue->catalog->getAvatars($set->id)->firstOrFail();

        $response = $this->postForm('/help/avatars/' . $set->id . '/set/' . $avatar->id . '/', [], $user);
        $catalogue->cleanUp();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame([400, 400, IMAGETYPE_WEBP], $this->stored());
    }

    private function user(): User
    {
        return FunctionalUserFactory::create(['id' => self::USER_ID, 'name' => 'Pippin', 'sex' => 'm']);
    }

    private function upload(User $as, string $path, bool $byScript): Response
    {
        return $this->handleRequest(
            '/profile/' . self::USER_ID . '/edit/avatar',
            'POST',
            $this->withCsrfToken(),
            cookies: $this->actingAs($as),
            files: ['imagefile' => new UploadedFile($path, 'avatar.png', 'image/png', null, true)],
            server: $byScript ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : [],
        );
    }

    /** @return array{int, int, int} The width, the height and the format of the stored avatar. */
    private function stored(): array
    {
        $size = getimagesize(UPLOAD_PATH . 'users/avatar/' . self::USER_ID . '.webp');
        self::assertIsArray($size);

        return [$size[0], $size[1], $size[2]];
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function picture(int $width, int $height): string
    {
        $path = $this->temporaryFile();
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 120, 200));
        imagepng($image, $path);

        return $path;
    }

    private function temporaryFile(): string
    {
        return $this->temporaryFiles[] = sys_get_temp_dir() . '/johncms-avatar-' . bin2hex(random_bytes(6)) . '.png';
    }
}
