<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\Http\PageMeta;
use PHPUnit\Framework\TestCase;

/**
 * A page gets a description only when it says more than the title does.
 */
final class PageMetaTest extends TestCase
{
    protected function setUp(): void
    {
        // d__() is only declared once a translator is registered.
        TranslatorFunctions::register(new Translator());
    }

    public function testADescriptionOfItsOwnIsKept(): void
    {
        $meta = new PageMeta('Downloads', 1, 'Files for the site');

        self::assertSame('Downloads', $meta->title);
        self::assertSame('Files for the site', $meta->description);
    }

    public function testWithoutADescriptionThereIsNone(): void
    {
        self::assertSame('', (new PageMeta('Downloads', 1))->description);
        self::assertSame('', (new PageMeta('Downloads', 3))->description, 'The number of the page alone is not a description.');
    }

    public function testADescriptionThatRepeatsTheTitleIsDropped(): void
    {
        self::assertSame('', (new PageMeta('Talk', 2, ' Talk '))->description);
    }

    public function testTheSecondPageNamesItsNumberInBoth(): void
    {
        $meta = new PageMeta('Talk', 2, 'About talk');
        $suffix = ' — ' . d__('system', 'Page') . ' 2';

        self::assertSame('Talk' . $suffix, $meta->title);
        self::assertSame('About talk' . $suffix, $meta->description);
    }
}
