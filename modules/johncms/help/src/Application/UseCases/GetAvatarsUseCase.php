<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Auth\CurrentUser;

final readonly class GetAvatarsUseCase
{
    public const PER_PAGE = 50;

    private const int PREVIEWS = 5;

    public function __construct(
        private CurrentUser $currentUser,
    ) {
    }

    /**
     * The sets of the catalogue, each with a few of its avatars to show what it holds.
     *
     * @return list<array{url: string, name: string, count: int, previews: list<string>}>
     */
    public function sets(): array
    {
        $sets = [];
        foreach (glob(ASSETS_PATH . 'avatars/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            $files = $this->files($id);
            $sets[] = [
                'url'      => '/help/avatars/' . $id . '/',
                'name'     => $this->directoryTitle($id),
                'count'    => count($files),
                'previews' => array_map(
                    static fn(string $file): string => '/assets/avatars/' . $id . '/' . basename($file),
                    array_slice($files, 0, self::PREVIEWS)
                ),
            ];
        }

        return $sets;
    }

    public function directoryExists(string $id): bool
    {
        // The name comes from the address: only a directory right inside the catalogue counts.
        return $id !== '' && $id[0] !== '.' && basename($id) === $id && is_dir($this->directory($id));
    }

    public function directoryTitle(string $id): string
    {
        $nameFile = $this->directory($id) . '/name.txt';
        $name = is_file($nameFile) ? trim((string) file_get_contents($nameFile)) : '';

        return $name !== '' ? $name : $id;
    }

    public function count(string $id): int
    {
        return count($this->files($id));
    }

    /**
     * @return list<array{picture: string, set_url: string}>
     */
    public function getPage(string $id, int $limit, int $offset): array
    {
        $items = [];
        foreach (array_slice($this->files($id), $offset, $limit) as $file) {
            $baseName = pathinfo($file, PATHINFO_FILENAME);
            $items[] = [
                'picture' => '/assets/avatars/' . $id . '/' . basename($file),
                'set_url' => ($this->currentUser->isValid() && is_numeric($baseName))
                    ? '/help/avatars/' . $id . '/set/' . $baseName . '/'
                    : '',
            ];
        }

        return $items;
    }

    private function directory(string $id): string
    {
        return ASSETS_PATH . 'avatars/' . $id;
    }

    /**
     * @return list<string>
     */
    private function files(string $id): array
    {
        return glob($this->directory($id) . '/*.png') ?: [];
    }
}
