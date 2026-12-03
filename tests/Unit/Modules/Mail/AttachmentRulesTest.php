<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Mail;

use Johncms\Modules\Mail\Application\Services\AttachmentRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AttachmentRulesTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'a name as it came' => ['Отчёт за Май (final).PDF', 'Отчёт за Май (final).PDF'];
        yield 'without the path' => ['C:\\Users\\me\\photo.jpg', 'photo.jpg'];
        yield 'without control characters' => ["evil\u{202E}gpj.exe", 'evilgpj.exe'];
        yield 'a long name keeps its extension' => [str_repeat('a', 200) . '.zip', str_repeat('a', 116) . '.zip'];
    }

    #[DataProvider('names')]
    public function testTheFileKeepsTheNameItCameWithMadeSafe(string $clientName, string $expected): void
    {
        self::assertSame($expected, (new AttachmentRules())->cleanName($clientName));
    }

    public function testTheExtensionIsReadInLowerCase(): void
    {
        self::assertSame('pdf', (new AttachmentRules())->extensionOf('Report.PDF'));
        self::assertSame('', (new AttachmentRules())->extensionOf('README'));
    }

    public function testProgramsAreNotAmongTheDefaults(): void
    {
        foreach (['exe', 'msi', 'apk', 'jar', 'bat', 'js'] as $extension) {
            self::assertNotContains($extension, AttachmentRules::DEFAULT_EXTENSIONS);
        }
    }
}
