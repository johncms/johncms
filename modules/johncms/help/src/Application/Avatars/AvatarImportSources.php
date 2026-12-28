<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Avatars;

use Johncms\Modules\Help\Application\DTO\AvatarImportSourceDTO;
use Johncms\System\i18n\MessageTranslations;

/**
 * Where the catalogue is filled from: the sets the CMS ships, and the folders the catalogue was
 * read from before it moved to the database (public/assets/avatars), with what the administrator
 * put there.
 */
final readonly class AvatarImportSources
{
    /**
     * The cats of the releases up to 10.0, by the SHA-1 of the file. The shipped sets replace
     * them, so they are not carried over.
     */
    private const array REPLACED = [
        'eac31808d5132be9c53c717943360fca9864da08',
        '7e420c8d5375c3decb3b6afa9af6a23df7ce213a',
        'bb615a811be5b44dd46e397f1a9336b6f807c1fc',
        '22cbb398c958c133e734aa8a13efeb2f94ad003a',
        'acdb53041a205ac06308c1a4ab4ed05a7c82d0e2',
        '3e1c0eac19b8be451cba0e0aa9a24fb0a3a103e2',
        'c957955d6d4b11adbf07b86afdd3e59e0e977fb6',
        '6e3ec4122c320d0464da65fc675d60195df1d7c1',
        '4b96db84b9410069dfe1b93ae1856a7e9330394e',
        'fcca92555ce0b19d4fddf0f9de19fdb08c20d20c',
    ];

    public function __construct(
        private MessageTranslations $translations,
        private ?string $shipped = null,
        private string $legacy = ASSETS_PATH . 'avatars',
    ) {
    }

    /** @return list<AvatarImportSourceDTO> */
    public function all(): array
    {
        return [...$this->shipped(), ...$this->legacy()];
    }

    /** @return list<AvatarImportSourceDTO> */
    private function shipped(): array
    {
        $module = dirname(__DIR__, 3);
        $names = $this->translations->collect($module . '/locale', static fn (): array => [
            'cats'    => d__('help', 'Cats'),
            'dogs'    => d__('help', 'Dogs'),
            'animals' => d__('help', 'Animals'),
            'nature'  => d__('help', 'Nature'),
            'flowers' => d__('help', 'Flowers'),
            'cars'    => d__('help', 'Vintage cars'),
            'space'   => d__('help', 'Space'),
        ]);

        $root = $this->shipped ?? $module . '/resources/avatars';
        $sources = [];
        foreach ($names as $code => $setNames) {
            $sources[] = new AvatarImportSourceDTO(
                key: 'shipped:' . $code,
                names: $setNames,
                files: glob($root . '/' . $code . '/*.webp') ?: [],
            );
        }

        return $sources;
    }

    /** @return list<AvatarImportSourceDTO> */
    private function legacy(): array
    {
        $sources = [];
        foreach (glob($this->legacy . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $folder = basename($directory);
            $nameFile = $directory . '/name.txt';
            $name = is_file($nameFile) ? trim((string) file_get_contents($nameFile)) : '';

            $sources[] = new AvatarImportSourceDTO(
                // A hash, since a folder may be named longer than the column.
                key: 'folder:' . sha1($folder),
                names: [(string) config('johncms.lng', 'en') => mb_substr(mb_scrub($name !== '' ? $name : $folder), 0, 100)],
                files: array_values(array_filter(
                    glob($directory . '/*.png') ?: [],
                    static fn (string $file): bool => ! in_array(sha1_file($file), self::REPLACED, true),
                )),
            );
        }

        return $sources;
    }
}
