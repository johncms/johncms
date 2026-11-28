<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Auth\CurrentUser;
use Johncms\Utils\Transliterator;

final readonly class GetUserSmiliesUseCase
{
    public const USER_SMILIES_MAX = 20;

    private const int PREVIEWS = 6;

    public function __construct(
        private CurrentUser $currentUser,
    ) {
    }

    public function isValidCategory(string $cat): bool
    {
        $validCats = array_map('basename', glob(ASSETS_PATH . 'emoticons/user/*', GLOB_ONLYDIR) ?: []);

        return in_array($cat, $validCats, true);
    }

    public function categoryTitle(string $cat): string
    {
        return $this->categories()[$cat] ?? ucfirst($cat);
    }

    /**
     * The sets of smilies anyone may use, by name, each with a few of its smilies.
     *
     * @return list<array{url: string, name: string, count: int, previews: list<string>}>
     */
    public function sets(): array
    {
        $sets = [];
        foreach (glob(ASSETS_PATH . 'emoticons/user/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $cat = basename($dir);
            $files = $this->files($cat);
            $sets[] = [
                'url'      => '/help/smilies/' . urlencode($cat) . '/',
                'name'     => $this->categoryTitle($cat),
                'count'    => count($files),
                'previews' => array_map(
                    static fn(string $file): string => '/assets/emoticons/user/' . $cat . '/' . basename($file),
                    array_slice($files, 0, self::PREVIEWS)
                ),
            ];
        }

        usort($sets, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $sets;
    }

    public function count(string $cat): int
    {
        return count($this->files($cat));
    }

    public function userSmiliesCount(): int
    {
        return count($this->userSmilies());
    }

    /**
     * @return list<array{can_add: bool, lat_smile: string, smile: string, picture: string}>
     */
    public function getPage(string $cat, int $limit, int $offset): array
    {
        $userSmilies = $this->userSmilies();

        $items = [];
        foreach (array_slice($this->files($cat), $offset, $limit) as $file) {
            $smile = preg_replace('#^(.*?)\.(gif|jpg|png)$#isU', '$1', basename($file));
            $items[] = [
                'can_add'   => $this->currentUser->isValid() && ! in_array($smile, $userSmilies),
                'lat_smile' => $smile,
                'smile'     => Transliterator::toCyrillic($smile),
                'picture'   => '/assets/emoticons/user/' . $cat . '/' . basename($file),
            ];
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    private function files(string $cat): array
    {
        return glob(ASSETS_PATH . 'emoticons/user/' . $cat . '/*.{gif,jpg,png}', GLOB_BRACE) ?: [];
    }

    /**
     * @return list<string>
     */
    private function userSmilies(): array
    {
        return is_array($this->currentUser->user()->smileys) ? array_values($this->currentUser->user()->smileys) : [];
    }

    /**
     * @return array<string, string>
     */
    private function categories(): array
    {
        return [
            'animals'       => __('Animals'),
            'brawl_weapons' => __('Brawl, Weapons'),
            'emotions'      => __('Emotions'),
            'flowers'       => __('Flowers'),
            'food_alcohol'  => __('Food, Alcohol'),
            'gestures'      => __('Gestures'),
            'holidays'      => __('Holidays'),
            'love'          => __('Love'),
            'misc'          => __('Miscellaneous'),
            'music'         => __('Music, Dancing'),
            'sports'        => __('Sports'),
            'technology'    => __('Technology'),
        ];
    }
}
