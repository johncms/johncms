<?php

declare(strict_types=1);

namespace Tests\Functional\Help;

use Dom\HTMLDocument;
use Johncms\Modules\Help\Application\Services\HelpPermissions;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Users\User;
use Johncms\Users\UserImages;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\AvatarCatalogFixture;
use Tests\Support\FunctionalUserFactory;

final class AvatarAdminTest extends FunctionalTestCase
{
    private const int USER_ID = 2_000_000_022;

    private AvatarCatalogFixture $avatars;

    private User $admin;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->avatars = new AvatarCatalogFixture($this->container());
        $this->admin = FunctionalUserFactory::createWithPermissions(['admin.access', HelpPermissions::MANAGE_AVATARS]);
    }

    protected function tearDown(): void
    {
        $this->avatars->cleanUp();
        $this->container()->get(UserImages::class)->deleteAvatar(self::USER_ID);
        array_map(unlink(...), array_filter($this->temporaryFiles, is_file(...)));
        $this->temporaryFiles = [];
        parent::tearDown();
    }

    public function testThePermissionIsNeeded(): void
    {
        $set = $this->avatars->set('Cats', 1);
        $staff = FunctionalUserFactory::createWithPermissions(['admin.access']);

        self::assertSame(403, $this->handleRequest('/admin/avatars', cookies: $this->actingAs($staff))->getStatusCode());
        self::assertSame(403, $this->postForm('/admin/avatars/' . $set->id . '/delete', [], $staff)->getStatusCode());
        self::assertNotNull($this->avatars->catalog->findSet($set->id));
    }

    public function testASetIsCreatedRenamedAndHidden(): void
    {
        $this->postForm('/admin/avatars/new', ['name' => ['ru' => ' Космос ', 'en' => 'Space', 'de' => ' '], 'active' => '1'], $this->admin);
        $set = AvatarSet::query()->firstOrFail();
        self::assertSame(['en' => 'Space', 'ru' => 'Космос'], $this->sorted($set->names));
        self::assertTrue($set->active);

        $response = $this->postForm('/admin/avatars/' . $set->id . '/edit', ['name' => ['ru' => 'Планеты']], $this->admin);

        self::assertSame('/admin/avatars/' . $set->id, $response->headers->get('Location'));
        $set->refresh();
        // The English name goes with the rest: it named what the set was before.
        self::assertSame(['ru' => 'Планеты'], $set->names);
        self::assertFalse($set->active);
    }

    public function testASetNeedsANameInTheDefaultLanguage(): void
    {
        $response = $this->postForm('/admin/avatars/new', ['name' => ['ru' => '  ', 'en' => 'Space'], 'name_language' => 'en'], $this->admin);

        $page = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);
        self::assertNotNull($page->querySelector('[data-language-panel="ru"]:not([hidden]) input.is-invalid'));
        self::assertSame('Space', $page->querySelector('input[name="name[en]"]')?->getAttribute('value'));
        self::assertSame(0, AvatarSet::query()->count());
    }

    public function testPicturesAreAddedAndABrokenFileIsNamed(): void
    {
        $set = $this->avatars->set('Cats');

        $this->upload($set, [
            new UploadedFile($this->picture(900, 600), 'wide.png', 'image/png', null, true),
            new UploadedFile($this->temporaryFile('not a picture'), 'broken.png', 'image/png', null, true),
        ]);

        $avatar = Avatar::query()->where('set_id', $set->id)->sole();
        self::assertSame([400, 400, IMAGETYPE_WEBP], array_slice((array) getimagesize(UPLOAD_PATH . $avatar->path), 0, 3));
        $page = (string) $this->handleRequest('/admin/avatars/' . $set->id, cookies: $this->actingAs($this->admin))->getContent();
        self::assertStringContainsString($avatar->path, $page);
        self::assertStringContainsString('broken.png', $page);
    }

    public function testChosenAvatarsAreMovedAndThoseOfAnotherSetAreLeft(): void
    {
        $from = $this->avatars->set('From', 2);
        $other = $this->avatars->set('Other', 1);
        $target = $this->avatars->set('Target');
        $chosen = $this->avatars->catalog->getAvatars($from->id)->firstOrFail();
        $foreign = $this->avatars->catalog->getAvatars($other->id)->firstOrFail();

        $this->postForm('/admin/avatars/' . $from->id . '/bulk', [
            'bulk_action' => 'move',
            'target'      => (string) $target->id,
            'ids'         => [(string) $chosen->id, (string) $foreign->id],
        ], $this->admin);

        self::assertSame($target->id, $chosen->refresh()->set_id);
        self::assertSame($other->id, $foreign->refresh()->set_id);
        self::assertSame(1, $this->avatars->catalog->countAvatars($from->id));
    }

    public function testDeletingAsksFirst(): void
    {
        $set = $this->avatars->set('Cats', 1);
        $avatar = $this->avatars->catalog->getAvatars($set->id)->firstOrFail();
        $fields = ['bulk_action' => 'delete', 'ids' => [(string) $avatar->id]];

        $response = $this->postForm('/admin/avatars/' . $set->id . '/bulk', $fields, $this->admin);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('name="confirmed"', (string) $response->getContent());
        self::assertSame(1, $this->avatars->catalog->countAvatars($set->id));

        $this->postForm('/admin/avatars/' . $set->id . '/bulk', $fields + ['confirmed' => '1'], $this->admin);

        self::assertSame(0, $this->avatars->catalog->countAvatars($set->id));
        // The files go after the commit, which the transaction around the test never reaches.
        $this->avatars->files->delete([$avatar->path]);
    }

    public function testAMemberKeepsTheAvatarOfADeletedSet(): void
    {
        $set = $this->avatars->set('Cats', 1);
        $avatar = $this->avatars->catalog->getAvatars($set->id)->firstOrFail();
        $member = FunctionalUserFactory::create(['id' => self::USER_ID]);
        $this->postForm('/help/avatars/' . $set->id . '/set/' . $avatar->id . '/', [], $member);

        $this->postForm('/admin/avatars/' . $set->id . '/delete', [], $this->admin);

        self::assertNull($this->avatars->catalog->findSet($set->id));
        self::assertSame(0, Avatar::query()->where('set_id', $set->id)->count());
        self::assertTrue($this->container()->get(UserImages::class)->hasAvatar(self::USER_ID));
        // The files go after the commit, which the transaction around the test never reaches.
        $this->avatars->files->delete([$avatar->path]);
    }

    public function testTheSetsChangePlaces(): void
    {
        $this->avatars->set('First');
        $second = $this->avatars->set('Second');
        $this->avatars->set('Third');

        $this->postForm('/admin/avatars/' . $second->id . '/order', ['direction' => 'up'], $this->admin);
        self::assertSame('Second, First, Third', $this->order());

        $this->postForm('/admin/avatars/' . $second->id . '/order', ['direction' => 'up'], $this->admin);
        self::assertSame('Second, First, Third', $this->order());
    }

    /** @phpstan-impure */
    private function order(): string
    {
        return implode(', ', $this->avatars->names());
    }

    /**
     * @param array<string, string> $names
     * @return array<string, string>
     */
    private function sorted(array $names): array
    {
        ksort($names);

        return $names;
    }

    /** @param list<UploadedFile> $files */
    private function upload(AvatarSet $set, array $files): void
    {
        $this->handleRequest(
            '/admin/avatars/' . $set->id . '/upload',
            'POST',
            $this->withCsrfToken(),
            cookies: $this->actingAs($this->admin),
            files: ['pictures' => $files],
        );
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function picture(int $width, int $height): string
    {
        $path = $this->temporaryFile('');
        imagepng(imagecreatetruecolor($width, $height), $path);

        return $path;
    }

    private function temporaryFile(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
