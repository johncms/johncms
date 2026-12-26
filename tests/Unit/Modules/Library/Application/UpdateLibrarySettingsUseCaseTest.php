<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Library\Application;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\Modules\Library\Application\Exceptions\SettingsFormException;
use Johncms\Seo\MetaTagsValidator;
use Johncms\Modules\Library\Application\UseCases\UpdateLibrarySettingsUseCase;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use Johncms\Seo\MetaTags;
use Johncms\Validator\RuleCompiler;
use Johncms\Validator\RuleFactories\StringLengthRuleFactory;
use Johncms\Validator\SymfonyValidator;
use Johncms\Validator\Translation\GettextTranslator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class UpdateLibrarySettingsUseCaseTest extends TestCase
{
    protected function setUp(): void
    {
        TranslatorFunctions::register(new Translator());
    }

    public function testTheSwitchOfTheCommentsAndTheMetaTagsAreSaved(): void
    {
        $settings = $this->settings();

        $this->useCase($settings)->execute(false, new MetaTags(' Free programs ', "Programs\nand music"));

        self::assertFalse($settings->comments);
        self::assertSame('Free programs', $settings->meta?->title);
        self::assertSame('Programs and music', $settings->meta->description);
    }

    public function testTagsThatAreTooLongAreRefusedAndNothingIsSaved(): void
    {
        $settings = $this->settings();

        try {
            $this->useCase($settings)->execute(true, new MetaTags(str_repeat('a', 256), str_repeat('b', 501)));
            self::fail('The form had to be refused.');
        } catch (SettingsFormException $e) {
            self::assertSame(['meta_title', 'meta_description'], array_keys($e->errors));
        }

        self::assertNull($settings->comments);
    }

    private function useCase(LibrarySettingsRepositoryInterface $settings): UpdateLibrarySettingsUseCase
    {
        $engine = Validation::createValidatorBuilder()->setTranslator(new GettextTranslator())->getValidator();
        $validator = new SymfonyValidator($engine, new RuleCompiler([new StringLengthRuleFactory()]));

        return new UpdateLibrarySettingsUseCase($settings, new MetaTagsValidator($validator));
    }

    /** @return LibrarySettingsRepositoryInterface&object{comments: ?bool, meta: ?MetaTags} */
    private function settings(): LibrarySettingsRepositoryInterface
    {
        return new class implements LibrarySettingsRepositoryInterface {
            public ?bool $comments = null;
            public ?MetaTags $meta = null;

            public function commentsEnabled(): bool
            {
                return true;
            }

            public function indexMeta(): MetaTags
            {
                return new MetaTags();
            }

            public function save(bool $commentsEnabled, MetaTags $indexMeta): void
            {
                $this->comments = $commentsEnabled;
                $this->meta = $indexMeta;
            }
        };
    }
}
