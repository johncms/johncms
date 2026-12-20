<?php

declare(strict_types=1);

namespace Tests\Unit\i18n;

use Johncms\Cache\CacheInterface;
use Johncms\Console\Commands\I18nStatusCommand;
use Johncms\Modules\Manifest\ModuleManifest;
use Johncms\Modules\ModuleRepositoryInterface;
use Johncms\System\i18n\Coverage\DomainCoverageDTO;
use Johncms\System\i18n\Coverage\MissingTranslationDTO;
use Johncms\System\i18n\Coverage\TranslationCoverage;
use Johncms\System\i18n\ScanDomainResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\InMemoryCache;

/**
 * The share of the strings of the templates a language has a translation of.
 */
final class TranslationCoverageTest extends TestCase
{
    private const string POLISH_FORMS = 'Plural-Forms: nplurals=3; plural=(n==1 ? 0 : n<5 ? 1 : 2);';

    private string $root;
    private CacheInterface $cache;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DS . 'johncms-coverage-' . uniqid() . DS;
        $this->cache = InMemoryCache::create();
        $this->write('system/locale/de.ini', 'name = Deutsch');
        $this->write('system/locale/en.ini', 'name = English');
        $this->write('system/locale/system.pot', $this->entry('Save'));
        $this->write('system/locale/de.po', $this->entry('Save', 'Speichern'));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testAStringCountsOnceEveryFormOfItIsTranslated(): void
    {
        $plural = "msgid \"%d file\"\nmsgid_plural \"%d files\"\n";
        $this->write('modules/vasya/blog/locale/blog.pot', $this->entry('One') . $this->entry('Two') . $plural . "msgstr[0] \"\"\nmsgstr[1] \"\"\n\n");
        $this->write(
            'modules/vasya/blog/locale/pl.po',
            "msgid \"\"\nmsgstr \"" . self::POLISH_FORMS . "\\n\"\n\n"
            . $this->entry('One', 'Jeden') . $this->entry('Two') . $this->entry('Gone from the code', 'Nie ma')
            . $plural . "msgstr[0] \"%d plik\"\nmsgstr[1] \"%d pliki\"\nmsgstr[2] \"\"\n\n"
        );

        $blog = $this->domain('pl', 'blog');

        self::assertSame([3, 1, 2, 33], [$blog->total, $blog->translated, $blog->missing(), $blog->percent()]);
        self::assertSame('Blog', $blog->moduleName);
    }

    public function testAMissingFileAndAMissingTemplateAreToldApart(): void
    {
        $this->write('modules/vasya/blog/locale/blog.pot', $this->entry('One'));

        $blog = $this->domain('de', 'blog');
        self::assertFalse($blog->hasFile);
        self::assertSame(0, $blog->percent());

        unlink($this->root . 'modules/vasya/blog/locale/blog.pot');
        $blog = $this->domain('de', 'blog');
        self::assertNull($blog->total);
        self::assertNull($blog->percent());
    }

    public function testOneMissingStringOutOfManyIsNotRoundedToAHundred(): void
    {
        $template = $dictionary = '';
        foreach (range(1, 300) as $number) {
            $template .= $this->entry('String ' . $number);
            $dictionary .= $this->entry('String ' . $number, $number === 300 ? '' : 'Text');
        }
        $this->write('modules/vasya/blog/locale/blog.pot', $template);
        $this->write('modules/vasya/blog/locale/de.po', $dictionary);

        self::assertSame(99, $this->domain('de', 'blog')->percent());
        self::assertSame(99, $this->coverage()->forLocale('de')->percent());
    }

    public function testTheLeastTranslatedDomainComesFirst(): void
    {
        $this->write('modules/vasya/blog/locale/blog.pot', $this->entry('One'));

        $domains = $this->coverage()->forLocale('de')->domains;

        self::assertSame(['blog', 'system'], array_map(static fn (DomainCoverageDTO $domain): string => $domain->domain, $domains));
    }

    public function testACountIsKeptUntilTheDictionaryOrItsTemplateChanges(): void
    {
        self::assertSame(100, $this->domain('de', 'system')->percent());

        // The same size and time: the kept count answers, the file is not read.
        $path = $this->root . 'system/locale/de.po';
        $time = (int) filemtime($path);
        $this->write('system/locale/de.po', str_replace('"Save"', '"Safe"', (string) file_get_contents($path)));
        touch($path, $time);
        clearstatcache();
        self::assertSame(100, $this->domain('de', 'system')->percent());

        touch($path, $time + 10);
        clearstatcache();
        self::assertSame(0, $this->domain('de', 'system')->percent());

        $this->write('system/locale/system.pot', $this->entry('Safe') . $this->entry('Close'));
        clearstatcache();
        self::assertSame(50, $this->domain('de', 'system')->percent());
    }

    public function testTheMissingStringsCarryTheirContextAndPlace(): void
    {
        $this->write(
            'system/locale/system.pot',
            $this->entry('Save') . "#: system/src/Session.php:12\nmsgctxt \"session\"\nmsgid \"End\"\nmsgstr \"\"\n\n"
        );

        self::assertEquals(
            [new MissingTranslationDTO('End', null, 'session', ['system/src/Session.php:12'])],
            $this->coverage()->missing('de', 'system')
        );
        self::assertSame([], $this->coverage()->missing('de', 'nothing'));
    }

    public function testTheCommandFailsOnlyWhenAskedToBeStrict(): void
    {
        $this->write('modules/vasya/blog/locale/blog.pot', $this->entry('<b>One</b>'));
        $command = new CommandTester(new I18nStatusCommand($this->coverage(), $this->root));

        self::assertSame(Command::SUCCESS, $command->execute(['--missing' => true]));
        self::assertStringContainsString('<b>One</b>', $command->getDisplay());
        self::assertSame(Command::FAILURE, $command->execute(['--strict' => true, '--module' => ['blog']]));
        self::assertSame(Command::SUCCESS, $command->execute(['--strict' => true, '--module' => ['system']]));
        self::assertSame(Command::INVALID, $command->execute(['--module' => ['nothing']]));
        self::assertSame(Command::INVALID, $command->execute(['--locale' => ['en']]));
    }

    private function domain(string $locale, string $name): DomainCoverageDTO
    {
        $domain = $this->coverage()->forLocale($locale)->domain($name);
        self::assertNotNull($domain);

        return $domain;
    }

    private function coverage(): TranslationCoverage
    {
        @mkdir($this->root . 'modules/vasya/blog/locale', 0777, true);
        $blog = new ModuleManifest(key: 'vasya/blog', alias: 'blog', path: $this->root . 'modules/vasya/blog', name: 'Blog');
        $modules = $this->createStub(ModuleRepositoryInterface::class);
        $modules->method('all')->willReturn(['vasya/blog' => $blog]);

        return new TranslationCoverage(new ScanDomainResolver($modules, $this->root), $modules, $this->cache, $this->root);
    }

    private function entry(string $original, string $translation = ''): string
    {
        return 'msgid "' . $original . "\"\nmsgstr \"" . $translation . "\"\n\n";
    }

    private function write(string $path, string $content): void
    {
        @mkdir(dirname($this->root . $path), 0777, true);
        file_put_contents($this->root . $path, $content);
    }
}
