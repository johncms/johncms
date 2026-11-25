<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Domain\Enums;

enum AlbumImageVariant: string
{
    case Tile = 'tile';
    case TileLarge = 'tile-large';
    case Fit = 'fit';
    case Original = 'original';

    /** @return array{int, int} */
    public function bounds(): array
    {
        return match ($this) {
            self::Tile      => [320, 240],
            self::TileLarge => [640, 480],
            self::Fit       => [1280, 1280],
            self::Original  => [0, 0],
        };
    }
}
