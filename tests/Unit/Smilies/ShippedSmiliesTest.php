<?php

declare(strict_types=1);

namespace Tests\Unit\Smilies;

use Johncms\Reactions\ReactionSettings;
use Johncms\Smilies\ShippedSmilies;
use Johncms\Smilies\SmileyCodeFormat;
use PHPUnit\Framework\TestCase;

/** The list of the shipped smilies agrees with their files, and no code is given twice. */
final class ShippedSmiliesTest extends TestCase
{
    public function testEverySmileyHasBothPicturesAndCodesOfItsOwn(): void
    {
        $shipped = new ShippedSmilies();
        $codes = [];
        $listed = [];
        foreach ($shipped->sets() as $folder => $smilies) {
            foreach ($smilies as $name => $formerCodes) {
                self::assertSame([128, 128], array_slice((array) getimagesize($shipped->picture($folder, $name)), 0, 2), $name);
                self::assertSame([96, 96], array_slice((array) getimagesize($shipped->still($folder, $name)), 0, 2), $name);
                self::assertTrue(SmileyCodeFormat::isValid(':' . $name . ':'), $name);
                $listed[] = $shipped->picture($folder, $name);
                array_push($codes, ':' . $name . ':', ...$formerCodes);
            }
        }

        self::assertSame([], array_diff(glob(ROOT_PATH . 'system/resources/smilies/*/*.webp') ?: [], $listed), 'A picture is not in the list.');
        self::assertSame(array_unique($codes), $codes);
    }

    public function testTheDefaultReactionsHaveDifferentPictures(): void
    {
        $pictures = [];
        foreach ((new ShippedSmilies())->sets() as $smilies) {
            foreach ($smilies as $name => $formerCodes) {
                foreach (array_intersect(ReactionSettings::DEFAULT_ALLOWED, [':' . $name . ':', ...$formerCodes]) as $code) {
                    $pictures[$code] = $name;
                }
            }
        }

        self::assertCount(count(ReactionSettings::DEFAULT_ALLOWED), array_unique($pictures));
    }
}
