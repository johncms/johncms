<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Services;

use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidationResult;
use Johncms\Validator\ValidatorInterface;

/** Checks the meta tags of a file, a section or the main page; the errors are under meta_title and meta_description. */
final readonly class MetaTagsValidator
{
    private const int TITLE_LENGTH = 255;

    private const int DESCRIPTION_LENGTH = 500;

    public function __construct(
        private ValidatorInterface $validator,
    ) {
    }

    public function validate(MetaTags $meta): ValidationResult
    {
        return $this->validator->validate(['meta_title' => $meta->title, 'meta_description' => $meta->description], [
            'meta_title'       => [new StringLength(max: self::TITLE_LENGTH, allowEmpty: true)],
            'meta_description' => [new StringLength(max: self::DESCRIPTION_LENGTH, allowEmpty: true)],
        ]);
    }
}
