<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use getID3;
use getid3_writetags;

/**
 * The ID3 tags of an audio file of the downloads. The tags are kept in Windows-1251, as the
 * files of the downloads always had them, and handed out in UTF-8.
 */
final readonly class AudioTagsService
{
    private const array EXTENSIONS = ['mp3', 'aac'];
    public const array KEYS = ['artist', 'title', 'album', 'genre', 'year'];

    public function supports(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * @return array<string, string> One value per key of KEYS; empty for a file that is not audio.
     */
    public function read(string $path): array
    {
        if (! $this->supports($path) || ! is_file($path)) {
            return [];
        }

        $reader = new getID3();
        $reader->encoding = 'cp1251';
        $info = $reader->analyze($path);
        $stored = $info['tags']['id3v2'] ?? $info['tags']['id3v1'] ?? [];

        $tags = [];
        foreach (self::KEYS as $key) {
            $tags[$key] = (string) iconv('windows-1251', 'UTF-8//IGNORE', (string) ($stored[$key][0] ?? ''));
        }

        return $tags;
    }

    /**
     * @param array<string, string> $tags Keys outside KEYS are ignored.
     */
    public function write(string $path, array $tags): void
    {
        if (! $this->supports($path) || ! is_file($path)) {
            return;
        }

        $data = [];
        foreach (self::KEYS as $key) {
            $data[$key][0] = (string) iconv('UTF-8', 'windows-1251//TRANSLIT', $tags[$key] ?? '');
        }

        $writer = new getid3_writetags();
        $writer->filename = $path;
        $writer->tagformats = ['id3v1', 'id3v2.3'];
        $writer->tag_encoding = 'cp1251';
        $writer->tag_data = $data;
        $writer->WriteTags();
    }
}
