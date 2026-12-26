<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Domain\ValueObjects;

/**
 * The title and the description written for the search engines. Either may be empty: the page
 * then makes its own. The heading of the page never comes from here.
 */
final readonly class MetaTags
{
    public string $title;
    public string $description;

    public function __construct(string $title = '', string $description = '')
    {
        $this->title = self::singleLine($title);
        $this->description = self::singleLine($description);
    }

    /** A meta tag is one line, whatever was typed into the field. */
    private static function singleLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
