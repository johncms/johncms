<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\UseCases;

use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmileyDTO;
use Johncms\Smilies\VisitorSmilies;

/** The smilies the member keeps at hand in the editor. */
final readonly class GetMySmiliesUseCase
{
    public function __construct(private VisitorSmilies $smilies)
    {
    }

    public function count(): int
    {
        return count($this->smilies->picked());
    }

    /** @return list<array{key: string, code: string, alias: string, picture: string, motion: string}> */
    public function getPage(int $limit, int $offset): array
    {
        return array_map(
            static fn (SmileyDTO $smiley): array => [
                'key'     => SmileyCodeFormat::toKey($smiley->code),
                'code'    => $smiley->code,
                'alias'   => $smiley->aliases[0] ?? '',
                'picture' => $smiley->stillUrl(),
                'motion'  => $smiley->still === null ? '' : $smiley->url,
            ],
            array_slice($this->smilies->picked(), $offset, $limit),
        );
    }
}
