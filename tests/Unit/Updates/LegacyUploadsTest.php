<?php

declare(strict_types=1);

namespace Tests\Unit\Updates;

use Johncms\Updates\LegacyUploads;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LegacyUploadsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/johncms-uploads-' . uniqid();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testASiteWithoutTheOldFolderHasNothingToMove(): void
    {
        self::assertSame([], $this->uploads()->notMoved());
    }

    public function testFilesTheNewFolderLacksAreNamed(): void
    {
        $this->put('upload/mail/moved.txt');
        $this->put('public/upload/mail/moved.txt');
        $this->put('upload/mail/left.txt');
        $this->put('upload/mail/index.php');
        $this->put('upload/.htaccess');

        self::assertSame(['mail/left.txt'], $this->uploads()->notMoved());
    }

    public function testTheListIsLimited(): void
    {
        foreach (range(1, 4) as $number) {
            $this->put('upload/' . $number . '.txt');
        }

        self::assertCount(2, $this->uploads()->notMoved(2));
    }

    private function uploads(): LegacyUploads
    {
        return new LegacyUploads($this->root . '/upload', $this->root . '/public/upload/');
    }

    private function put(string $file): void
    {
        (new Filesystem())->dumpFile($this->root . '/' . $file, 'x');
    }
}
