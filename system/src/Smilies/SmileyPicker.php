<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * The smilies the editor offers, set by set: the ones a member picked, the simple ones, the
 * categories of the catalogue by name, and those of the staff to whom they are allowed.
 *
 * Read from the cached map, so the folders are not looked at. A code is offered in Latin letters;
 * its Cyrillic spelling, which draws the same picture, comes along as an alias.
 */
final readonly class SmileyPicker
{
    public const string OWN = 'my';

    public function __construct(
        private SmiliesMap $map,
        private SmileyCategories $categories,
    ) {
    }

    /**
     * @param list<string> $own The names of the smilies a member picked, without the colons.
     * @return list<SmileySetDTO>
     */
    public function sets(bool $withAdminSmilies, array $own = []): array
    {
        $map = $this->map->get();
        $paths = $withAdminSmilies ? $map['usr'] + $map['adm'] : $map['usr'];

        // The Cyrillic spelling of a code is kept with its Latin one, to be found by either.
        $aliases = [];
        foreach ($paths as $code => $path) {
            if ($code !== $this->code($this->folder($path), $path)) {
                $aliases[$path][] = $code;
            }
        }

        $folders = [];
        foreach ($paths as $code => $path) {
            $folder = $this->folder($path);
            if ($code === $this->code($folder, $path)) {
                $folders[$folder][] = new SmileyDTO(code: $code, path: '/' . $path, aliases: $aliases[$path] ?? []);
            }
        }

        $sets = [];
        $picked = $this->picked($folders, $own);
        if ($picked !== []) {
            $sets[] = new SmileySetDTO(id: self::OWN, title: d__('system', 'My smilies'), smilies: $picked);
        }
        if (isset($folders[SmileyFolders::SIMPLY])) {
            $sets[] = new SmileySetDTO(id: SmileyFolders::SIMPLY, title: d__('system', 'Simple'), smilies: $folders[SmileyFolders::SIMPLY]);
        }

        $categories = [];
        foreach ($folders as $folder => $smilies) {
            if (str_starts_with($folder, SmileyFolders::USER . '/')) {
                $categories[] = new SmileySetDTO(
                    id: $folder,
                    title: $this->categories->title(substr($folder, strlen(SmileyFolders::USER) + 1)),
                    smilies: $smilies,
                );
            }
        }
        usort($categories, static fn(SmileySetDTO $a, SmileySetDTO $b): int => strcasecmp($a->title, $b->title));
        array_push($sets, ...$categories);

        if (isset($folders[SmileyFolders::ADMIN])) {
            $sets[] = new SmileySetDTO(id: SmileyFolders::ADMIN, title: d__('system', 'For administration'), smilies: $folders[SmileyFolders::ADMIN]);
        }

        return $sets;
    }

    /**
     * A short sum of what sets() would give for the same arguments, apart from the names of the
     * sets, which depend on the language: it changes whenever the list does.
     *
     * @param list<string> $own
     */
    public function fingerprint(bool $withAdminSmilies, array $own = []): string
    {
        $map = $this->map->get();

        return hash('xxh3', serialize([$map['usr'], $withAdminSmilies ? $map['adm'] : [], $own]));
    }

    /**
     * The smilies a member picked, in their order. A name whose picture was taken out, or one of
     * the staff the member may no longer use, is left out.
     *
     * @param array<string, list<SmileyDTO>> $folders
     * @param list<string> $own
     * @return list<SmileyDTO>
     */
    private function picked(array $folders, array $own): array
    {
        $byCode = [];
        foreach ($folders as $smilies) {
            foreach ($smilies as $smiley) {
                $byCode[$smiley->code] = $smiley;
            }
        }

        $picked = [];
        foreach (array_unique($own) as $name) {
            $smiley = $byCode[':' . $name . ':'] ?? null;
            if ($smiley !== null) {
                $picked[] = $smiley;
            }
        }

        return $picked;
    }

    /** The folder of a picture relative to the root of the smilies: `simply`, `user/animals`. */
    private function folder(string $path): string
    {
        return substr(dirname($path), strlen(SmiliesMap::URL));
    }

    /** The code of a picture in Latin letters, the one its file is named by. */
    private function code(string $folder, string $path): string
    {
        $name = pathinfo($path, PATHINFO_FILENAME);

        return $folder === SmileyFolders::SIMPLY ? ':' . $name : ':' . $name . ':';
    }
}
