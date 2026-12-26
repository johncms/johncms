<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Downloads\Application;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\Modules\Downloads\Application\Exceptions\SettingsFormException;
use Johncms\Modules\Downloads\Application\Services\MetaTagsValidator;
use Johncms\Modules\Downloads\Application\UseCases\UpdateDownloadsSettingsUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadsSettingsRepositoryInterface;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;
use Johncms\Validator\RuleCompiler;
use Johncms\Validator\RuleFactories\StringLengthRuleFactory;
use Johncms\Validator\SymfonyValidator;
use Johncms\Validator\Translation\GettextTranslator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class UpdateDownloadsSettingsUseCaseTest extends TestCase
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

    private function useCase(DownloadsSettingsRepositoryInterface $settings): UpdateDownloadsSettingsUseCase
    {
        $engine = Validation::createValidatorBuilder()->setTranslator(new GettextTranslator())->getValidator();
        $validator = new SymfonyValidator($engine, new RuleCompiler([new StringLengthRuleFactory()]));

        return new UpdateDownloadsSettingsUseCase($settings, new MetaTagsValidator($validator));
    }

    /** @return DownloadsSettingsRepositoryInterface&object{comments: ?bool, meta: ?MetaTags} */
    private function settings(): DownloadsSettingsRepositoryInterface
    {
        return new class implements DownloadsSettingsRepositoryInterface {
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
