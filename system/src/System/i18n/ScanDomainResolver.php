<?php

declare(strict_types=1);

namespace Johncms\System\i18n;

use Johncms\Modules\Manifest\ModuleManifest;
use Johncms\Modules\ModuleRepositoryInterface;

/**
 * The domains the scanner writes a template for.
 *
 * The core and the installer are described here: their sources are part of the layout of the
 * CMS, not something a site configures. A module is not: its domain is its alias and its
 * dictionaries are in its locale directory, which is what the translator looks for at runtime, so
 * the scanner reads the same manifest rather than a second copy of it. A module without a locale
 * directory has no domain of its own and is left out.
 */
final readonly class ScanDomainResolver
{
    private const string LOCALE_DIRECTORY = 'locale';

    public function __construct(
        private ModuleRepositoryInterface $modules,
        private string $rootPath = ROOT_PATH,
    ) {
    }

    /**
     * The core first, then the modules of the site.
     *
     * Modules installed through Composer are packages of their own, with their own templates, and
     * are scanned only when asked for by name.
     *
     * @param list<string> $requestedModules Keys or aliases of modules to include wherever they lie.
     *
     * @return list<ScanDomain>
     */
    public function resolve(array $requestedModules = []): array
    {
        $domains = [];

        foreach ($this->coreDomains() as $domain) {
            $domains[$domain->name] = $domain;
        }

        foreach ($this->modules->all() as $manifest) {
            $requested = in_array($manifest->key, $requestedModules, true) || in_array($manifest->alias, $requestedModules, true);

            if (isset($domains[$manifest->alias]) || ! $this->hasLocale($manifest)) {
                continue;
            }

            if (! $requested && ! $this->isLocal($manifest)) {
                continue;
            }

            $domains[$manifest->alias] = $this->moduleDomain($manifest);
        }

        return array_values($domains);
    }

    /**
     * @return list<ScanDomain>
     */
    private function coreDomains(): array
    {
        return [
            new ScanDomain(
                name: Translator::SYSTEM_DOMAIN,
                target: 'system/locale',
                directories: [
                    'system/src',
                    'themes/default/templates',
                ],
                files: [
                    'system/helpers.php',
                    'system/bootstrap.php',
                    'config/places.global.php',
                    'config/notifications.global.php',
                ],
            ),
            new ScanDomain(
                name: 'install',
                target: 'public/install/locale',
                directories: ['public/install'],
            ),
        ];
    }
    private function moduleDomain(ModuleManifest $manifest): ScanDomain
    {
        $base = $this->relative($manifest->path);
        $directories = [];
        $files = [];

        foreach ($manifest->translations->sources as $source) {
            $path = $base . '/' . $source;

            if (is_file($this->rootPath . $path)) {
                $files[] = $path;
            } else {
                // A directory, or nothing yet: a module that has no config directory is fine.
                $directories[] = $path;
            }
        }

        return new ScanDomain(
            name: $manifest->alias,
            target: $base . '/' . self::LOCALE_DIRECTORY,
            directories: $directories,
            files: $files,
        );
    }

    private function hasLocale(ModuleManifest $manifest): bool
    {
        return is_dir($manifest->path . DIRECTORY_SEPARATOR . self::LOCALE_DIRECTORY);
    }

    /**
     * A module of the site itself, under modules/, as opposed to one Composer put into vendor/.
     */
    private function isLocal(ModuleManifest $manifest): bool
    {
        return str_starts_with($this->relative($manifest->path), 'modules/');
    }

    private function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = str_replace('\\', '/', rtrim($this->rootPath, '/\\')) . '/';

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
