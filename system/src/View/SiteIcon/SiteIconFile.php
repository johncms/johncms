<?php

declare(strict_types=1);

namespace Johncms\View\SiteIcon;

/**
 * The pictures drawn from the icon an administrator uploads. The value is the name of the file
 * and the key of its address in the `site_icon.urls` setting.
 */
enum SiteIconFile: string
{
    case Icon16 = 'icon-16';
    case Icon32 = 'icon-32';
    /** The largest raster icon Yandex takes; a search result of Google wants more than 48. */
    case Icon120 = 'icon-120';
    case Icon192 = 'icon-192';
    case Icon512 = 'icon-512';
    case Apple = 'apple-touch-icon';
    case Maskable192 = 'maskable-192';
    case Maskable512 = 'maskable-512';

    public function side(): int
    {
        return match ($this) {
            self::Icon16 => 16,
            self::Icon32 => 32,
            self::Icon120 => 120,
            self::Apple => 180,
            self::Icon192, self::Maskable192 => 192,
            self::Icon512, self::Maskable512 => 512,
        };
    }

    /**
     * The empty edge of an icon the system draws on a solid background, in pixels; null for one
     * that keeps its transparency.
     *
     * Android cuts a maskable icon to a shape of its own and promises to keep only the circle of
     * 80% in the middle. An eighth keeps a usual logo inside it; the corners of a picture filled
     * to the edges still stick out, but a margin that saves them too makes every logo tiny. iOS rounds the corners and paints what is transparent black.
     */
    public function margin(): ?int
    {
        return match ($this) {
            self::Maskable192, self::Maskable512 => intdiv($this->side(), 8),
            self::Apple => 0,
            default => null,
        };
    }

    /** What the manifest offers the icon for; null when it is not in the manifest. */
    public function manifestPurpose(): ?string
    {
        return match ($this) {
            self::Icon192, self::Icon512 => 'any',
            self::Maskable192, self::Maskable512 => 'maskable',
            default => null,
        };
    }
}
