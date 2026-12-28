<?php

declare(strict_types=1);

namespace Tests\Unit\Smilies;

use Johncms\Smilies\Domain\SmileySet;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\SmileyPicker;
use Johncms\Smilies\SmileySetDTO;
use Johncms\System\i18n\LocalizedText;
use Johncms\System\i18n\Translator;
use Tests\Support\SmileySetFactory;

final class SmileyPickerTest extends SmiliesTestCase
{
    public function testTheSetsComeInTheirOrderByTheirMainCodes(): void
    {
        $sets = $this->picker()->sets(withAdminSmilies: false);

        self::assertSame(['Simple', 'Animals'], array_map(static fn (SmileySetDTO $set): string => $set->title, $sets));
        self::assertSame(['1', '2'], array_map(static fn (SmileySetDTO $set): string => $set->id, $sets));
        self::assertEquals([new SmileyDTO(code: ':kot:', url: '/upload/kot.gif', aliases: [':кот:', ':cat:'])], $sets[1]->smilies);
    }

    public function testThePickedSmiliesComeFirstUnderAnyOfTheirCodesAndTheUnknownOnesAreLeftOut(): void
    {
        $sets = $this->picker()->sets(withAdminSmilies: false, own: ['cat', 'missing', 'ban', 'old', ':D', 'kot']);

        self::assertSame(SmileyPicker::OWN, $sets[0]->id);
        self::assertSame([':kot:', ':D'], $this->codes($sets[0]));
        self::assertSame([':ban:'], $this->codes($this->picker()->sets(withAdminSmilies: true, own: ['ban'])[0]));
    }

    public function testNoSetOfOnesOwnWhenNothingWasPicked(): void
    {
        self::assertSame('1', $this->picker()->sets(withAdminSmilies: false, own: ['missing'])[0]->id);
    }

    public function testTheFingerprintChangesWithTheList(): void
    {
        $guest = $this->picker()->fingerprint(withAdminSmilies: false);

        self::assertSame($guest, $this->picker()->fingerprint(withAdminSmilies: false));
        self::assertNotSame($guest, $this->picker()->fingerprint(withAdminSmilies: true));
        self::assertNotSame($guest, $this->picker()->fingerprint(withAdminSmilies: false, own: ['kot']));

        $this->cache->invalidateTags('smilies');

        self::assertNotSame($guest, $this->picker([SmileySetFactory::make(1, 'Zoo', [['z.gif', [':zebra:']]])])->fingerprint(withAdminSmilies: false));
    }

    /** @param list<SmileySet>|null $sets */
    private function picker(?array $sets = null): SmileyPicker
    {
        return new SmileyPicker($this->map($sets), new LocalizedText(new Translator()));
    }

    /** @return list<string> */
    private function codes(SmileySetDTO $set): array
    {
        return array_map(static fn (SmileyDTO $smiley): string => $smiley->code, $set->smilies);
    }
}
