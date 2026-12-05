<?php

declare(strict_types=1);

namespace Tests\Unit\Smilies;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\Smilies\SmileyCategories;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\SmileyFolders;
use Johncms\Smilies\SmileyPicker;
use Johncms\Smilies\SmileySetDTO;
use Johncms\Smilies\SmiliesMap;
use PHPUnit\Framework\TestCase;

final class SmileyPickerTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        TranslatorFunctions::register(new Translator());

        $this->base = sys_get_temp_dir() . '/smiley-picker-' . bin2hex(random_bytes(4));
        foreach (['simply', 'admin', 'user/animals', 'user/zoo', 'user/emotions'] as $folder) {
            mkdir($this->base . '/emoticons/' . $folder, 0777, true);
        }
        mkdir($this->base . '/cache');

        foreach (['simply/D.gif', 'admin/ban.png', 'user/animals/kot.gif', 'user/zoo/slon.gif', 'user/emotions/ura.gif'] as $file) {
            touch($this->base . '/emoticons/' . $file);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function testTheSetsComeInTheirOrderWithLatinCodesOnly(): void
    {
        $sets = $this->picker()->sets(withAdminSmilies: false);

        self::assertSame(['simply', 'user/animals', 'user/emotions', 'user/zoo'], $this->ids($sets));
        self::assertSame(['Simple', 'Animals', 'Emotions', 'Zoo'], array_map(static fn(SmileySetDTO $set): string => $set->title, $sets));
        self::assertSame([':D'], $this->codes($sets[0]));
        self::assertSame([':kot:'], $this->codes($sets[1]));
        self::assertSame('/assets/emoticons/user/animals/kot.gif', $sets[1]->smilies[0]->path);
        self::assertSame([':кот:'], $sets[1]->smilies[0]->aliases);
        self::assertSame([], $sets[0]->smilies[0]->aliases);
    }

    public function testTheSmiliesOfTheStaffAreOfferedOnlyToThem(): void
    {
        $sets = $this->picker()->sets(withAdminSmilies: true);

        self::assertSame('admin', end($sets)->id);
        self::assertSame([':ban:'], $this->codes(end($sets)));
    }

    public function testThePickedSmiliesComeFirstAndTheUnknownOnesAreLeftOut(): void
    {
        $sets = $this->picker()->sets(withAdminSmilies: false, own: ['slon', 'missing', 'ban', 'kot', 'slon']);

        self::assertSame(SmileyPicker::OWN, $sets[0]->id);
        self::assertSame([':slon:', ':kot:'], $this->codes($sets[0]));
    }

    public function testNoSetOfOnesOwnWhenNothingWasPicked(): void
    {
        self::assertNotContains(SmileyPicker::OWN, $this->ids($this->picker()->sets(withAdminSmilies: false, own: ['missing'])));
    }

    public function testTheFingerprintChangesWithTheList(): void
    {
        $picker = $this->picker();
        $guest = $picker->fingerprint(withAdminSmilies: false);

        self::assertSame($guest, $this->picker()->fingerprint(withAdminSmilies: false));
        self::assertNotSame($guest, $picker->fingerprint(withAdminSmilies: true));
        self::assertNotSame($guest, $picker->fingerprint(withAdminSmilies: false, own: ['kot']));

        touch($this->base . '/emoticons/user/zoo/zebra.gif');
        $rebuilt = new SmiliesMap(new SmileyFolders($this->base . '/emoticons'), $this->base . '/cache/');
        $rebuilt->rebuild();

        self::assertNotSame($guest, $this->picker()->fingerprint(withAdminSmilies: false));
    }

    private function picker(): SmileyPicker
    {
        return new SmileyPicker(
            map: new SmiliesMap(new SmileyFolders($this->base . '/emoticons'), $this->base . '/cache/'),
            categories: new SmileyCategories(),
        );
    }

    /**
     * @param list<SmileySetDTO> $sets
     * @return list<string>
     */
    private function ids(array $sets): array
    {
        return array_map(static fn(SmileySetDTO $set): string => $set->id, $sets);
    }

    /** @return list<string> */
    private function codes(SmileySetDTO $set): array
    {
        return array_map(static fn(SmileyDTO $smiley): string => $smiley->code, $set->smilies);
    }
}
