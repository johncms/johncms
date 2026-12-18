<?php

declare(strict_types=1);

namespace Tests\Unit\i18n;

use Johncms\Modules\Manifest\ModuleManifest;
use Johncms\Modules\Manifest\ModuleTranslations;
use Johncms\Modules\ModuleRepositoryInterface;
use Johncms\System\i18n\ScanDomain;
use Johncms\System\i18n\ScanDomainResolver;
use PHPUnit\Framework\TestCase;

/**
 * A module is a translation domain of its own as soon as it has a locale directory: the scanner
 * reads it from the manifest, as the translator does at runtime, instead of a list kept by hand.
 */
final class ScanDomainResolverTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DS . 'johncms-scan-' . uniqid() . DS;
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testTheCoreAndTheInstallerAreAlwaysThere(): void
    {
        $names = array_map(static fn (ScanDomain $domain): string => $domain->name, $this->resolver([])->resolve());

        self::assertSame(['system', 'install'], $names);
    }

    public function testAModuleWithALocaleDirectoryIsScannedWhereItsCodeLives(): void
    {
        $blog = $this->module('modules/vasya/blog', 'blog', locale: true);

        $domains = $this->modulesOf($this->resolver([$blog])->resolve());

        self::assertEquals(
            [
                new ScanDomain(
                    name: 'blog',
                    target: 'modules/vasya/blog/locale',
                    directories: ['modules/vasya/blog/src', 'modules/vasya/blog/templates', 'modules/vasya/blog/config'],
                ),
            ],
            $domains
        );
    }

    public function testAModuleWithoutALocaleDirectoryHasNoDomain(): void
    {
        $redirect = $this->module('modules/johncms/redirect', 'redirect', locale: false);

        self::assertSame([], $this->modulesOf($this->resolver([$redirect])->resolve()));
    }

    public function testTheSourcesAModuleListsAreSortedIntoDirectoriesAndFiles(): void
    {
        $blog = $this->module('modules/vasya/blog', 'blog', locale: true, sources: ['src', 'lib/Widgets.php']);
        mkdir($this->root . 'modules/vasya/blog/lib');
        touch($this->root . 'modules/vasya/blog/lib/Widgets.php');

        $domain = $this->modulesOf($this->resolver([$blog])->resolve())[0];

        self::assertSame(['modules/vasya/blog/src'], $domain->directories);
        self::assertSame(['modules/vasya/blog/lib/Widgets.php'], $domain->files);
    }

    public function testAComposerPackageIsScannedOnlyWhenNamed(): void
    {
        $package = $this->module('vendor/vasya/gallery', 'gallery', locale: true, key: 'vasya/gallery');

        self::assertSame([], $this->modulesOf($this->resolver([$package])->resolve()));
        self::assertSame('gallery', $this->modulesOf($this->resolver([$package])->resolve(['vasya/gallery']))[0]->name);
        self::assertSame('gallery', $this->modulesOf($this->resolver([$package])->resolve(['gallery']))[0]->name);
    }

    /**
     * @param list<ModuleManifest> $modules
     */
    private function resolver(array $modules): ScanDomainResolver
    {
        $byKey = [];
        foreach ($modules as $module) {
            $byKey[$module->key] = $module;
        }

        $repository = $this->createStub(ModuleRepositoryInterface::class);
        $repository->method('all')->willReturn($byKey);

        return new ScanDomainResolver(modules: $repository, rootPath: $this->root);
    }

    /**
     * @param list<string>|null $sources
     */
    private function module(string $path, string $alias, bool $locale, ?array $sources = null, ?string $key = null): ModuleManifest
    {
        $directory = $this->root . $path;
        mkdir($directory, 0o777, true);

        if ($locale) {
            mkdir($directory . DS . 'locale');
        }

        return new ModuleManifest(
            key: $key ?? basename(dirname($directory)) . '/' . basename($directory),
            alias: $alias,
            path: $directory,
            name: ucfirst($alias),
            translations: $sources === null ? new ModuleTranslations() : new ModuleTranslations($sources),
        );
    }

    /**
     * @param list<ScanDomain> $domains
     *
     * @return list<ScanDomain>
     */
    private function modulesOf(array $domains): array
    {
        return array_values(
            array_filter($domains, static fn (ScanDomain $domain): bool => ! in_array($domain->name, ['system', 'install'], true))
        );
    }
}
