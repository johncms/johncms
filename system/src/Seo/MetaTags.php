<?php

declare(strict_types=1);

namespace Johncms\Seo;

/**
 * The title and the description of a page written by hand for the search engines. Either may be
 * empty: the page then makes its own. The heading of the page never comes from here.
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

    /**
     * The columns of a record that carries them, null for what is left empty.
     *
     * @return array{meta_title: ?string, meta_description: ?string}
     */
    public function toColumns(): array
    {
        return [
            'meta_title'       => $this->title !== '' ? $this->title : null,
            'meta_description' => $this->description !== '' ? $this->description : null,
        ];
    }

    /** A meta tag is one line, whatever was typed into the field. */
    private static function singleLine(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
