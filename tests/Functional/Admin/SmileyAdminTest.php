<?php

declare(strict_types=1);

namespace Tests\Functional\Admin;

use Dom\HTMLDocument;
use Johncms\Modules\Admin\Application\Services\AdminPermissions;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmiliesRendererInterface;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\FunctionalUserFactory;
use Tests\Support\SmileyFixture;

final class SmileyAdminTest extends FunctionalTestCase
{
    private const string URL = '/admin/emoticons';

    private SmileyFixture $smilies;

    private User $admin;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->smilies = new SmileyFixture($this->container());
        $this->admin = FunctionalUserFactory::createWithPermissions(['admin.access', AdminPermissions::SMILIES_MANAGE]);
    }

    protected function tearDown(): void
    {
        $this->smilies->cleanUp();
        array_map(unlink(...), array_filter($this->temporaryFiles, is_file(...)));
        $this->temporaryFiles = [];
        parent::tearDown();
    }

    public function testThePermissionIsNeeded(): void
    {
        $set = $this->smilies->set('Animals', [':cat:']);
        $staff = FunctionalUserFactory::createWithPermissions(['admin.access']);

        self::assertSame(403, $this->postForm(self::URL . '/' . $set->id . '/delete', [], $staff)->getStatusCode());
        self::assertNotNull($this->smilies->repository->findSet($set->id));
    }

    public function testACategoryIsCreatedAndChanged(): void
    {
        $this->postForm(self::URL . '/new', ['name' => ['ru' => ' Космос ', 'en' => 'Space'], 'active' => '1'], $this->admin);
        $set = SmileySet::query()->sole();
        self::assertEquals(['ru' => 'Космос', 'en' => 'Space'], $set->names);
        self::assertSame([true, false], [$set->active, $set->staff]);

        $this->postForm(self::URL . '/' . $set->id . '/edit', ['name' => ['ru' => 'Планеты'], 'staff' => '1'], $this->admin);

        $set->refresh();
        self::assertSame(['ru' => 'Планеты'], $set->names);
        self::assertSame([false, true], [$set->active, $set->staff]);

        $response = $this->postForm(self::URL . '/new', ['name' => ['ru' => ' ', 'en' => 'Space']], $this->admin);
        self::assertNotNull($this->parse((string) $response->getContent())->querySelector('input.is-invalid[name="name[ru]"]'));
        self::assertSame(1, SmileySet::query()->count());
    }

    public function testTheCategoriesChangePlaces(): void
    {
        $this->smilies->set('First', [':a:']);
        $second = $this->smilies->set('Second', [':b:']);

        $this->postForm(self::URL . '/' . $second->id . '/order', ['direction' => 'up'], $this->admin);

        $page = $this->page(self::URL);
        $names = [];
        foreach ($page->querySelectorAll('.admin-list-name') as $link) {
            $names[] = $link->textContent;
        }
        self::assertSame(['Second', 'First'], $names);
    }

    public function testPicturesAreKeptAsTheyAreAndTheTakenCodeGetsANumber(): void
    {
        $set = $this->smilies->set('Animals', [':cat:']);
        $gif = $this->gif(40);

        $this->upload($set, [
            new UploadedFile($gif, 'Cat.gif', 'image/gif', null, true),
            new UploadedFile($this->gif(301), 'huge.gif', 'image/gif', null, true),
            new UploadedFile($this->temporaryFile('<svg xmlns="http://www.w3.org/2000/svg"/>'), 'vector.svg', 'image/svg+xml', null, true),
        ]);

        self::assertSame(2, $this->smilies->repository->countSmilies($set->id));
        $added = $this->smilies->smiley(':cat2:');
        self::assertFileEquals($gif, UPLOAD_PATH . $added->path);
        $page = (string) $this->page(self::URL . '/' . $set->id)->body?->textContent;
        self::assertStringContainsString('huge.gif, vector.svg', $page);
    }

    public function testARenamedSmileyIsStillDrawnByItsFormerCode(): void
    {
        $set = $this->smilies->set('Animals', [':cat:']);
        $other = $this->smilies->set('Other', [':dog:']);
        $smiley = $this->smilies->smiley(':cat:');

        $this->save($set, $smiley, ['code' => 'kitty', 'other_codes' => 'puss, :-3', 'set' => (string) $set->id, 'active' => '1']);
        self::assertSame(':cat:', $smiley->refresh()->mainCode(), 'A digit in a sign is refused.');

        $this->save($set, $smiley, ['code' => 'kitty', 'other_codes' => 'puss', 'set' => (string) $other->id]);

        $smiley->refresh()->load('codes');
        self::assertSame(':kitty:', $smiley->mainCode());
        self::assertSame([':puss:', ':cat:'], $smiley->otherCodes());
        self::assertSame([$other->id, false], [$smiley->set_id, $smiley->active]);
        // Hidden or not, the texts show it.
        self::assertStringContainsString($smiley->path, $this->draw(':cat:'));
        self::assertStringContainsString($smiley->path, $this->draw(':кот: :китты:'));
    }

    public function testACodeOfAnotherSmileyIsRefusedInAnySpelling(): void
    {
        $set = $this->smilies->set('Animals', [':cat:', ':kot:']);
        $smiley = $this->smilies->smiley(':cat:');

        foreach (['kot', 'кот'] as $code) {
            $page = $this->parse($this->save($set, $smiley, ['code' => $code, 'set' => (string) $set->id, 'active' => '1']));

            self::assertNotNull($page->querySelector('input[name="code"].is-invalid'), $code);
            self::assertSame(':cat:', $smiley->refresh()->mainCode());
        }
    }

    public function testAPictureIsReplacedAndABadOneChangesNothing(): void
    {
        $set = $this->smilies->set('Animals', [':cat:']);
        $smiley = $this->smilies->smiley(':cat:');
        $former = $smiley->path;
        $fields = ['code' => ':cat:', 'set' => (string) $set->id, 'active' => '1'];

        $this->save($set, $smiley, $fields, new UploadedFile($this->temporaryFile('no'), 'cat.gif', 'image/gif', null, true));
        self::assertSame($former, $smiley->refresh()->path);

        $gif = $this->gif(20);
        $this->save($set, $smiley, $fields, new UploadedFile($gif, 'cat.gif', 'image/gif', null, true));

        self::assertNotSame($former, $smiley->refresh()->path);
        self::assertFileEquals($gif, UPLOAD_PATH . $smiley->path);
    }

    public function testChosenSmiliesAreHiddenShownAndMoved(): void
    {
        $set = $this->smilies->set('Animals', [':cat:', ':dog:']);
        $target = $this->smilies->set('Target');
        $foreign = $this->smilies->set('Other', [':owl:']);
        $ids = [(string) $this->smilies->smiley(':cat:')->id, (string) $this->smilies->smiley(':owl:')->id];

        $this->bulk($set, ['bulk_action' => 'hide', 'ids' => $ids]);
        self::assertSame([false, true, true], $this->active());

        $this->bulk($set, ['bulk_action' => 'show', 'ids' => $ids]);
        self::assertSame([true, true, true], $this->active());

        $this->bulk($set, ['ids' => $ids, 'target' => (string) $target->id]);
        self::assertSame($target->id, $this->smilies->smiley(':cat:')->set_id);
        self::assertSame($foreign->id, $this->smilies->smiley(':owl:')->set_id, 'Not of the set that was open.');
    }

    public function testDeletingAsksFirstAndLeavesTheCodeInTheTexts(): void
    {
        $set = $this->smilies->set('Animals', [':cat:', ':dog:']);
        $fields = ['bulk_action' => 'delete', 'ids' => [(string) $this->smilies->smiley(':cat:')->id]];

        self::assertStringContainsString('name="confirmed"', $this->bulk($set, $fields));
        self::assertSame(2, $this->smilies->repository->countSmilies($set->id));

        $this->bulk($set, $fields + ['confirmed' => '1']);

        self::assertSame(1, $this->smilies->repository->countSmilies($set->id));
        self::assertSame('Hi :cat:', $this->draw('Hi :cat:'));

        $this->postForm(self::URL . '/' . $set->id . '/delete', [], $this->admin);
        self::assertSame(0, Smiley::query()->count());
        self::assertSame(':dog:', $this->draw(':dog:'));
    }

    /**
     * @return list<bool>
     * @phpstan-impure
     */
    private function active(): array
    {
        return array_values(Smiley::query()->get()->sortBy('id')->map(static fn (Smiley $smiley): bool => $smiley->active)->all());
    }

    private function draw(string $text): string
    {
        return $this->container()->get(SmiliesRendererInterface::class)->render($text);
    }

    /** @param array<string, mixed> $fields */
    private function bulk(SmileySet $set, array $fields): string
    {
        return (string) $this->postForm(self::URL . '/' . $set->id . '/bulk', $fields, $this->admin)->getContent();
    }

    /** @param array<string, string> $fields */
    private function save(SmileySet $set, Smiley $smiley, array $fields, ?UploadedFile $picture = null): string
    {
        return (string) $this->handleRequest(
            self::URL . '/' . $set->id . '/' . $smiley->id . '/edit',
            'POST',
            $this->withCsrfToken($fields),
            cookies: $this->actingAs($this->admin),
            files: $picture === null ? [] : ['picture' => $picture],
        )->getContent();
    }

    /** @param list<UploadedFile> $files */
    private function upload(SmileySet $set, array $files): void
    {
        $this->handleRequest(
            self::URL . '/' . $set->id . '/upload',
            'POST',
            $this->withCsrfToken(),
            cookies: $this->actingAs($this->admin),
            files: ['pictures' => $files],
        );
    }

    private function page(string $uri): HTMLDocument
    {
        $response = $this->handleRequest($uri, cookies: $this->actingAs($this->admin));
        self::assertSame(200, $response->getStatusCode(), $uri);

        return $this->parse((string) $response->getContent());
    }

    private function parse(string $content): HTMLDocument
    {
        return HTMLDocument::createFromString($content, LIBXML_NOERROR);
    }

    /** @param int<1, max> $side */
    private function gif(int $side): string
    {
        $path = $this->temporaryFile('');
        imagegif(imagecreatetruecolor($side, $side), $path);

        return $path;
    }

    private function temporaryFile(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'smiley');
        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
