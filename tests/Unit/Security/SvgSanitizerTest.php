<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use Johncms\Security\SvgSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SvgSanitizerTest extends TestCase
{
    private const string OPEN = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10">';

    public function testADrawingKeepsWhatItIsDrawnWith(): void
    {
        $svg = self::OPEN . '<defs><linearGradient id="a"><stop offset="0" stop-color="#fff"/></linearGradient></defs>'
            . '<style>@media (prefers-color-scheme: dark) { path { fill: #fff } }</style>'
            . '<path fill="url(#a)" style="stroke: url( \'#a\' )" d="M0 0h10v10z"/><use xlink:href="#a"/></svg>';

        self::assertSame($svg, (new SvgSanitizer())->sanitize($svg));
    }

    #[DataProvider('dangers')]
    public function testWhatIsDangerousIsDropped(string $danger, string $trace): void
    {
        $clean = (new SvgSanitizer())->sanitize(self::OPEN . $danger . '<path d="M0 0h1"/></svg>');

        self::assertNotNull($clean);
        self::assertStringContainsString('M0 0h1', $clean);
        self::assertStringNotContainsStringIgnoringCase($trace, $clean);
    }

    /** @return array<string, array{string, string}> */
    public static function dangers(): array
    {
        return [
            'script'            => ['<script>alert(1)</script>', 'alert'],
            'prefixed script'   => ['<x:script xmlns:x="http://www.w3.org/2000/svg">alert(1)</x:script>', 'alert'],
            'nested script'     => ['<g><g><script>alert(1)</script></g></g>', 'alert'],
            'html script'       => ['<script xmlns="http://www.w3.org/1999/xhtml">alert(1)</script>', 'alert'],
            'foreign object'    => ['<foreignObject><b xmlns="http://www.w3.org/1999/xhtml" onclick="alert(1)"/></foreignObject>', 'alert'],
            'event handler'     => ['<rect onload="alert(1)"/>', 'alert'],
            'link'              => ['<a href="javascript:alert(1)"><rect/></a>', 'alert'],
            'animated link'     => ['<rect><animate attributeName="href" to="javascript:alert(1)"/></rect>', 'alert'],
            'external use'      => ['<use xlink:href="https://evil.example/x.svg#a"/>', 'evil'],
            'external picture'  => ['<image href="https://evil.example/x.png"/>', 'evil'],
            'svg in a picture'  => ['<image href="data:image/svg+xml;base64,AAAA"/>', 'data:'],
            'external fill'     => ['<rect fill="url(https://evil.example/x)"/>', 'evil'],
            'quoted fill'       => ['<rect style="fill: url( \'https://evil.example/x\')"/>', 'evil'],
            'imported style'    => ['<style>@import "https://evil.example/x.css";</style>', 'evil'],
            'escaped style'     => ['<style>rect { fill: \\75rl(https://evil.example/x) }</style>', 'evil'],
            'instruction'       => ['<?xml-stylesheet href="https://evil.example/x.css"?>', 'evil'],
        ];
    }

    public function testTheDocumentTypeIsLeftBehind(): void
    {
        $clean = (new SvgSanitizer())->sanitize(
            '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]>' . self::OPEN . '<path d="M0 0h1"/><text>&x;</text></svg>'
        );

        self::assertNotNull($clean);
        self::assertStringStartsWith('<svg', $clean);
        self::assertStringNotContainsString('&x;', $clean);
        self::assertStringNotContainsString('root:', $clean);
    }

    #[DataProvider('notDrawings')]
    public function testWhatIsNotADrawingIsRefused(string $text): void
    {
        self::assertNull((new SvgSanitizer())->sanitize($text));
    }

    /** @return array<string, array{string}> */
    public static function notDrawings(): array
    {
        return [
            'nothing'           => [''],
            'text'              => ['not an svg'],
            'html'              => ['<html><body/></html>'],
            'without namespace' => ['<svg><path d="M0 0"/></svg>'],
            'only a script'     => [self::OPEN . '<script>alert(1)</script></svg>'],
        ];
    }
}
