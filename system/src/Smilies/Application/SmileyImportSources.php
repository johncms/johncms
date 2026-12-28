<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application;

use Johncms\Smilies\Application\DTO\SmileyImportSourceDTO;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmileyFolders;
use Johncms\System\i18n\LocalizedText;
use Johncms\System\i18n\MessageTranslations;

/**
 * Where the smilies are filled from: the folders of public/assets/emoticons, those the CMS ships
 * and those the administrator added, which the site read the smilies from up to 10.0.
 */
final readonly class SmileyImportSources
{
    private const int NAME_LENGTH = 100;

    public function __construct(
        private SmileyFolders $folders,
        private MessageTranslations $translations,
        private LocalizedText $localizedText,
    ) {
    }

    /** @return list<string> The keys of the sources, without the names that take long to collect. */
    public function keys(): array
    {
        return array_map(self::key(...), array_keys($this->folders->pictures()));
    }

    /**
     * In the order the editor showed them: the simple ones, the categories by their names, those
     * of the staff.
     *
     * @return list<SmileyImportSourceDTO>
     */
    public function all(): array
    {
        $names = $this->names();
        $simple = [];
        $categories = [];
        $staff = [];

        foreach ($this->folders->pictures() as $folder => $files) {
            $source = new SmileyImportSourceDTO(
                key: self::key($folder),
                names: $names[basename($folder)] ?? [
                    (string) config('johncms.lng', 'en') => mb_substr(mb_scrub(ucfirst(basename($folder))), 0, self::NAME_LENGTH),
                ],
                staff: $folder === SmileyFolders::ADMIN,
                files: $this->codes($folder, $files),
            );
            if ($folder === SmileyFolders::SIMPLY) {
                $simple[] = $source;
            } elseif ($folder === SmileyFolders::ADMIN) {
                $staff[] = $source;
            } else {
                $categories[$this->localizedText->pick($source->names) . "\0" . $folder] = $source;
            }
        }
        ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);

        return [...$simple, ...array_values($categories), ...$staff];
    }

    private static function key(string $folder): string
    {
        // A hash, since a folder may be named longer than the column.
        return 'folder:' . sha1($folder);
    }

    /**
     * @param list<string> $files
     * @return array<string, string>
     */
    private function codes(string $folder, array $files): array
    {
        $codes = [];
        foreach ($files as $file) {
            $name = mb_scrub(pathinfo($file, PATHINFO_FILENAME));
            $code = $folder === SmileyFolders::SIMPLY ? ':' . $name : ':' . $name . ':';
            $codes[$this->folders->path($folder, $file)] = mb_strlen($code) > SmileyCodeFormat::MAX_LENGTH ? SmileyCodeFormat::fromFileName($file) : $code;
        }

        return $codes;
    }

    /** @return array<string, array<string, string>> The names in every language, by the folder. */
    private function names(): array
    {
        return $this->translations->collect(ROOT_PATH . 'system/locale', static fn (): array => [
            'simply'        => d__('system', 'Simple'),
            'animals'       => d__('system', 'Animals'),
            'brawl_weapons' => d__('system', 'Brawl, Weapons'),
            'emotions'      => d__('system', 'Emotions'),
            'flowers'       => d__('system', 'Flowers'),
            'food_alcohol'  => d__('system', 'Food, Alcohol'),
            'gestures'      => d__('system', 'Gestures'),
            'holidays'      => d__('system', 'Holidays'),
            'love'          => d__('system', 'Love'),
            'misc'          => d__('system', 'Miscellaneous'),
            'music'         => d__('system', 'Music, Dancing'),
            'sports'        => d__('system', 'Sports'),
            'technology'    => d__('system', 'Technology'),
            'admin'         => d__('system', 'For administration'),
        ]);
    }
}
