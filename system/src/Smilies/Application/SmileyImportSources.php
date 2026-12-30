<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application;

use Johncms\Smilies\Application\DTO\SmileyImportSourceDTO;
use Johncms\Smilies\ShippedSmilies;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmileyFolders;
use Johncms\System\i18n\LocalizedText;
use Johncms\System\i18n\MessageTranslations;

/**
 * Where the smilies are filled from: the sets the CMS ships, and the folders of
 * public/assets/emoticons, which the site read the smilies from up to 10.0. Of those folders the
 * pictures the administrator added are taken, and the former ones of the CMS that nothing replaces.
 */
final readonly class SmileyImportSources
{
    private const int NAME_LENGTH = 100;

    public function __construct(
        private SmileyFolders $folders,
        private ShippedSmilies $shipped,
        private MessageTranslations $translations,
        private LocalizedText $localizedText,
    ) {
    }

    /** @return list<string> The keys of the sources, without the names that take long to collect. */
    public function keys(): array
    {
        return [
            ...array_map(self::shippedKey(...), array_keys($this->shipped->sets())),
            ...array_map(self::key(...), array_keys($this->folders->pictures())),
        ];
    }

    /**
     * The shipped ones, then the folders in the order the editor showed them: the simple ones, the
     * categories by their names, those of the staff.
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
            $codes = $this->codes($folder, $files);
            $source = new SmileyImportSourceDTO(
                key: self::key($folder),
                names: $names[basename($folder)] ?? [
                    (string) config('johncms.lng', 'en') => mb_substr(mb_scrub(ucfirst(basename($folder))), 0, self::NAME_LENGTH),
                ],
                staff: $folder === SmileyFolders::ADMIN,
                files: $codes,
                // The former pictures of the CMS are kept for the texts that hold them.
                active: array_any(array_keys($codes), fn (string $file): bool => ! $this->shipped->isRetired($file)),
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

        return [...$this->shipped($names), ...$simple, ...array_values($categories), ...$staff];
    }

    /**
     * @param array<string, array<string, string>> $names By the folder.
     * @return list<SmileyImportSourceDTO>
     */
    private function shipped(array $names): array
    {
        $sources = [];
        foreach ($this->shipped->sets() as $folder => $smilies) {
            $files = [];
            $aliases = [];
            $stills = [];
            foreach ($smilies as $name => $formerCodes) {
                $file = $this->shipped->picture($folder, $name);
                $files[$file] = ':' . $name . ':';
                $aliases[$file] = $formerCodes;
                $stills[$file] = $this->shipped->still($folder, $name);
            }

            $sources[] = new SmileyImportSourceDTO(
                key: self::shippedKey($folder),
                names: $names[$folder],
                staff: $folder === SmileyFolders::ADMIN,
                files: $files,
                shipped: true,
                aliases: $aliases,
                stills: $stills,
            );
        }

        return $sources;
    }

    private static function shippedKey(string $folder): string
    {
        return 'shipped:' . $folder;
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
            $path = $this->folders->path($folder, $file);
            if ($this->shipped->isReplaced($path)) {
                continue;
            }
            $name = mb_scrub(pathinfo($file, PATHINFO_FILENAME));
            $code = $folder === SmileyFolders::SIMPLY ? ':' . $name : ':' . $name . ':';
            $codes[$path] = mb_strlen($code) > SmileyCodeFormat::MAX_LENGTH ? SmileyCodeFormat::fromFileName($file) : $code;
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
