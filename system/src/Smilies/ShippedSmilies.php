<?php

declare(strict_types=1);

namespace Johncms\Smilies;

/**
 * The smilies the CMS ships (system/resources/smilies), and what became of those of the releases up
 * to 10.0.
 *
 * @phpstan-type Manifest array{
 *     sets: array<string, array<string, list<string>>>,
 *     replaced: list<string>,
 *     retired: list<string>,
 * }
 */
final class ShippedSmilies
{
    private const string EXTENSION = '.webp';

    /** @var Manifest|null */
    private ?array $manifest = null;

    public function __construct(private readonly string $root = ROOT_PATH . 'system/resources/smilies')
    {
    }

    /** @return array<string, array<string, list<string>>> By the folder: the names, each with the former codes it takes over. */
    public function sets(): array
    {
        return $this->manifest()['sets'];
    }

    public function picture(string $folder, string $name): string
    {
        return $this->root . '/' . $folder . '/' . $name . self::EXTENSION;
    }

    /** The same smiley without the motion. */
    public function still(string $folder, string $name): string
    {
        return $this->root . '/' . $folder . '/still/' . $name . self::EXTENSION;
    }

    /** Whether the file is a former picture that a new one replaces. */
    public function isReplaced(string $file): bool
    {
        return in_array(sha1_file($file), $this->manifest()['replaced'], true);
    }

    /** Whether the file is a former picture that nothing replaces. */
    public function isRetired(string $file): bool
    {
        return in_array(sha1_file($file), $this->manifest()['retired'], true);
    }

    /** @return Manifest */
    private function manifest(): array
    {
        return $this->manifest ??= require $this->root . '/smilies.php';
    }
}
