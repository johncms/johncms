<?php

declare(strict_types=1);

namespace Tests\Unit\System\i18n;

use Johncms\System\i18n\MessageTranslations;
use Johncms\System\i18n\Translator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class MessageTranslationsTest extends TestCase
{
    private string $locales;

    protected function setUp(): void
    {
        $this->locales = sys_get_temp_dir() . '/johncms-locales-' . bin2hex(random_bytes(6));
        mkdir($this->locales);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->locales);
    }

    public function testCollectsTheTranslatedLanguagesAndRestoresTheCurrentOne(): void
    {
        $this->dictionary('de', ['Cats' => 'Katzen', 'Dogs' => 'Hunde']);
        $this->dictionary('fr', ['Cats' => 'Chats']);
        $translator = new Translator();
        $translator->setLocale('fr');
        $translator->addTranslationDomain('zoo', $this->locales, false);

        $texts = (new MessageTranslations($translator))->collect($this->locales, static fn (): array => [
            'cats' => $translator->dgettext('zoo', 'Cats'),
            'dogs' => $translator->dgettext('zoo', 'Dogs'),
        ]);

        self::assertSame([
            'cats' => ['en' => 'Cats', 'de' => 'Katzen', 'fr' => 'Chats'],
            'dogs' => ['en' => 'Dogs', 'de' => 'Hunde'],
        ], $texts);
        self::assertSame('fr', $translator->getLocale());
        self::assertSame('Chats', $translator->dgettext('zoo', 'Cats'));
    }

    /** @param array<string, string> $messages */
    private function dictionary(string $language, array $messages): void
    {
        $dictionary = ['domain' => 'zoo', 'plural-forms' => 'nplurals=2; plural=(n != 1);', 'messages' => ['' => $messages]];
        file_put_contents($this->locales . '/' . $language . '.lng.php', '<?php return ' . var_export($dictionary, true) . ';');
    }
}
