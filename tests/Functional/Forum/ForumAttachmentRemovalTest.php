<?php

declare(strict_types=1);

namespace Tests\Functional\Forum;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Database\ConnectionInterface;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Modules\Forum\Domain\Storage\ForumAttachmentStorageInterface;
use Johncms\Users\User;
use Tests\Functional\FunctionalTestCase;
use Tests\Support\Fixture;
use Tests\Support\FunctionalUserFactory;

/**
 * The attachments go off the disk with the posts they belong to, and only with those: a topic
 * keeps its files wherever it is moved, and a file two posts share stays while one of them is left.
 */
final class ForumAttachmentRemovalTest extends FunctionalTestCase
{
    private int $category;
    private int $section;
    private int $other;
    private User $supervisor;

    /** @var list<string> */
    private array $written = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->supervisor = FunctionalUserFactory::createSupervisor();
        $this->category = $this->section('Category', 0, 0);
        $this->section = $this->section('Section', $this->category, 1);
        $this->other = $this->section('Other', $this->section('Projects', 0, 0), 1);
    }

    protected function tearDown(): void
    {
        // The directory is the one of the site: only the files written here are deleted.
        foreach ($this->written as $name) {
            $this->storage()->delete($name);
        }
        $this->written = [];

        parent::tearDown();
    }

    public function testATopicTakesItsFilesToAnotherSection(): void
    {
        $topic = $this->topic($this->section);
        $visible = $this->attach($topic);
        $hidden = $this->attach($topic, ['del' => 1]);

        $this->postForm('/forum/move-topic/' . $topic . '/', ['submit' => '1', 'razd' => (string) $this->other], $this->supervisor);

        $category = (int) Capsule::table('forum_sections')->where('id', $this->other)->value('parent');
        self::assertSame([$category, $this->other], $this->place($visible));
        self::assertSame([$category, $this->other], $this->place($hidden));
    }

    public function testASectionIsDeletedWithTheFilesOfItsTopicsAlone(): void
    {
        // The files of topics moved before still name the section they were moved from.
        $movedAway = $this->attach($this->topic($this->other), ['subcat' => $this->section]);
        $movedHere = $this->attach($this->topic($this->section), ['subcat' => $this->other]);
        $own = $this->attach($this->topic($this->section));

        $this->postForm('/admin/forum/sections/' . $this->section . '/delete', ['mode' => 'destroy'], $this->supervisor);

        self::assertSame([true, true], [$this->isKnown($movedAway), $this->storage()->exists($movedAway)]);
        self::assertSame([false, false], [$this->isKnown($movedHere), $this->storage()->exists($movedHere)]);
        self::assertSame([false, false], [$this->isKnown($own), $this->storage()->exists($own)]);
    }

    public function testTheTopicsOfADeletedSectionTakeTheirFilesAlong(): void
    {
        $elsewhere = $this->attach($this->topic($this->other), ['subcat' => $this->section]);
        $own = $this->attach($this->topic($this->section));
        $target = $this->section('Target', $this->category, 1);

        $this->postForm('/admin/forum/sections/' . $this->section . '/delete', ['mode' => 'move', 'target' => $target], $this->supervisor);

        self::assertSame([$this->category, $target], $this->place($own));
        self::assertNotSame($target, $this->place($elsewhere)[1]);
    }

    public function testAFileAnotherPostSharesStaysUntilThatOneIsDeleted(): void
    {
        $first = $this->topic($this->section);
        $second = $this->topic($this->other);
        $name = $this->attach($first);
        Fixture::insert('cms_forum_files', ['topic' => $second, 'filename' => $name]);

        $this->postForm('/forum/delete-topic/' . $first . '/', ['confirmed' => '1', 'del' => '2'], $this->supervisor);
        self::assertTrue($this->storage()->exists($name));

        $this->postForm('/forum/delete-topic/' . $second . '/', ['confirmed' => '1', 'del' => '2'], $this->supervisor);
        self::assertFalse($this->storage()->exists($name));
    }

    public function testEmptyingTheHiddenTopicsTakesTheirFilesOffTheDisk(): void
    {
        $hidden = $this->attach($this->topic($this->section, ['deleted' => 1]), ['del' => 1]);
        $kept = $this->attach($this->topic($this->section));

        $this->postForm('/admin/forum/hidden/purge?tab=topics', [], $this->supervisor);

        self::assertSame([false, false], [$this->isKnown($hidden), $this->storage()->exists($hidden)]);
        self::assertTrue($this->storage()->exists($kept));
    }

    public function testTheMigrationReturnsTheFilesToTheirTopics(): void
    {
        $lost = $this->attach($this->topic($this->section), ['cat' => 0, 'subcat' => $this->other]);
        $withoutTopic = $this->attach(0, ['cat' => 7, 'subcat' => 8]);

        $migration = require ROOT_PATH . 'modules/johncms/forum/migrations/2026_12_25_130000_align_file_sections.php';
        $migration->bind($this->container()->get(SchemaInterface::class), $this->container()->get(ConnectionInterface::class));
        $migration->up();

        self::assertSame([$this->category, $this->section], $this->place($lost));
        self::assertSame([7, 8], $this->place($withoutTopic));
    }

    private function storage(): ForumAttachmentStorageInterface
    {
        return $this->container()->get(ForumAttachmentStorageInterface::class);
    }

    /** @return array{int, int} The category and the section the row of the file names. */
    private function place(string $name): array
    {
        $row = (array) Capsule::table('cms_forum_files')->where('filename', $name)->first();

        return [(int) $row['cat'], (int) $row['subcat']];
    }

    private function isKnown(string $name): bool
    {
        return Capsule::table('cms_forum_files')->where('filename', $name)->exists();
    }

    private function section(string $name, int $parent, int $type): int
    {
        return Fixture::insert('forum_sections', [
            'name'         => $name,
            'slug'         => strtolower($name),
            'parent'       => $parent,
            'description'  => '',
            'section_type' => $type,
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function topic(int $section, array $attributes = []): int
    {
        return Fixture::insert('forum_topic', $attributes + [
            'section_id' => $section,
            'name'       => 'A topic',
            'slug'       => 'topic-' . bin2hex(random_bytes(4)),
            'user_id'    => 1,
            'user_name'  => 'Author',
        ]);
    }

    /**
     * A file on the disk with its row.
     *
     * @param array<string, mixed> $attributes
     */
    private function attach(int $topic, array $attributes = []): string
    {
        $name = 'functional-test-' . bin2hex(random_bytes(8)) . '.txt';
        $source = (string) tempnam(sys_get_temp_dir(), 'attachment');
        file_put_contents($source, 'A file');
        $this->storage()->storeFile($name, $source);
        unlink($source);
        $this->written[] = $name;

        Fixture::insert('cms_forum_files', $attributes + [
            'cat'      => $this->category,
            'subcat'   => $this->section,
            'topic'    => $topic,
            'filename' => $name,
        ]);

        return $name;
    }
}
