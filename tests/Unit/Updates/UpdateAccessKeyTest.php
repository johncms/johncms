<?php

declare(strict_types=1);

namespace Tests\Unit\Updates;

use Johncms\Updates\UpdateAccessKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UpdateAccessKeyTest extends TestCase
{
    private string $directory;

    private UpdateAccessKey $key;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/johncms-update-key-' . uniqid();
        mkdir($this->directory);
        $this->key = new UpdateAccessKey($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testOnlyTheFileOfThisVisitorConfirms(): void
    {
        $owner = $this->key->generate();
        $stranger = $this->key->generate();
        self::assertNotSame($owner, $stranger);
        self::assertFalse($this->key->isConfirmed($owner));

        touch($this->directory . '/' . $owner);

        self::assertTrue($this->key->isConfirmed($owner));
        self::assertFalse($this->key->isConfirmed($stranger));

        $this->key->forget($owner);
        self::assertFileDoesNotExist($this->directory . '/' . $owner);
    }

    #[DataProvider('foreignNames')]
    public function testAnExistingFileUnderAnotherNameNeitherConfirmsNorIsDeleted(string $name): void
    {
        touch($this->directory . '/system-update.json');

        self::assertFalse($this->key->isConfirmed($name));
        $this->key->forget($name);
        self::assertFileExists($this->directory . '/system-update.json');
    }

    /** @return iterable<string, array{string}> */
    public static function foreignNames(): iterable
    {
        yield 'empty' => [''];
        yield 'another file' => ['system-update.json'];
        yield 'a path' => ['../' . 'update-' . str_repeat('a', 32) . '.txt'];
        yield 'a line break' => ['update-' . str_repeat('a', 32) . ".txt\n"];
    }
}
