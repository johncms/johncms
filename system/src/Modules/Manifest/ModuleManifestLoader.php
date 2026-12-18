<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Manifest;

use Johncms\Modules\Exceptions\InvalidModuleManifestException;

/**
 * Reads module.php and answers with a manifest, or refuses with a message saying what is wrong
 * with the file.
 *
 * The manifest is a PHP array rather than JSON, the same as a theme manifest: the file is
 * required, not parsed, and nothing of the module is loaded to read it.
 */
final readonly class ModuleManifestLoader
{
    public const string MANIFEST = 'module.php';

    /** `vendor/name`, the form of a Composer package name. */
    private const string KEY_PATTERN = '/^[a-z0-9][a-z0-9_-]*\/[a-z0-9][a-z0-9_-]*$/';

    /** Flat: a Twig namespace ends at the first slash, and a dictionary is a file name. */
    private const string ALIAS_PATTERN = '/^[a-z0-9][a-z0-9_.-]*$/';

    /**
     * The key a manifest claims, without asking where the file lies.
     *
     * For an archive that has just been unpacked into a temporary directory: the key is what says
     * where the module belongs, so it has to be read before the files are moved there. Everything
     * else about the manifest is checked afterwards, by load(), in the place it names.
     *
     * @throws InvalidModuleManifestException
     */
    public function keyOf(string $directory): string
    {
        $file = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . self::MANIFEST;

        if (! is_file($file)) {
            throw new InvalidModuleManifestException(sprintf('The module in "%s" has no %s.', $directory, self::MANIFEST));
        }

        /** @psalm-suppress UnresolvableInclude */
        $manifest = require $file;

        if (! is_array($manifest)) {
            throw new InvalidModuleManifestException(sprintf('"%s" must return an array.', $file));
        }

        $key = $this->string($manifest, 'key', $file);

        if ($key === null) {
            throw new InvalidModuleManifestException(sprintf('"%s" declares no key.', $file));
        }

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidModuleManifestException(
                sprintf('"%s" declares the key "%s", which is not of the form vendor/name.', $file, $key)
            );
        }

        return $key;
    }

    /**
     * @param string $directory The module directory, the one holding module.php.
     * @throws InvalidModuleManifestException
     */
    public function load(string $directory): ModuleManifest
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $file = $directory . DIRECTORY_SEPARATOR . self::MANIFEST;

        if (! is_file($file)) {
            throw new InvalidModuleManifestException(sprintf('The module in "%s" has no %s.', $directory, self::MANIFEST));
        }

        /** @psalm-suppress UnresolvableInclude */
        $manifest = require $file;

        if (! is_array($manifest)) {
            throw new InvalidModuleManifestException(sprintf('"%s" must return an array.', $file));
        }

        $key = $this->key($manifest, $file, $directory);
        $name = basename($key);

        return new ModuleManifest(
            key: $key,
            alias: $this->alias($manifest, $file, $key),
            path: $directory,
            name: $this->string($manifest, 'name', $file) ?? ucfirst($name),
            version: $this->string($manifest, 'version', $file),
            system: $this->bool($manifest, 'system', $file),
            autoload: $this->autoload($manifest, $file),
            requires: $this->requirements($manifest, $file),
            assets: $this->assets($manifest, $file),
            translations: $this->translations($manifest, $file),
        );
    }

    /**
     * The key has to name the place the file lies in. Both are the identity of the module, and a
     * module answering to a key other than its own directory would be found by the registry and
     * missed by everything resolving a path — the classic half-installed module.
     *
     * @param array<mixed> $manifest
     */
    private function key(array $manifest, string $file, string $directory): string
    {
        $key = $this->string($manifest, 'key', $file);

        if ($key === null) {
            throw new InvalidModuleManifestException(sprintf('"%s" declares no key.', $file));
        }

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidModuleManifestException(
                sprintf('"%s" declares the key "%s", which is not of the form vendor/name.', $file, $key)
            );
        }

        $expected = basename(dirname($directory)) . '/' . basename($directory);
        if ($key !== $expected) {
            throw new InvalidModuleManifestException(
                sprintf('"%s" declares the key "%s" but lies in "%s".', $file, $key, $expected)
            );
        }

        return $key;
    }

    /**
     * Absent, the alias is the key with the slash replaced: `vasya/blog` becomes `vasya.blog`.
     * Long, but always free — which a module declaring a short alias of its own is not, and that
     * is for the registry to check when it is installed.
     *
     * @param array<mixed> $manifest
     */
    private function alias(array $manifest, string $file, string $key): string
    {
        $alias = $this->string($manifest, 'alias', $file);

        if ($alias === null) {
            return str_replace('/', '.', $key);
        }

        if (preg_match(self::ALIAS_PATTERN, $alias) !== 1) {
            throw new InvalidModuleManifestException(
                sprintf(
                    '"%s" declares the alias "%s". An alias is a Twig namespace and the name of a dictionary,'
                    . ' so it may only hold lowercase letters, digits, dots, hyphens and underscores.',
                    $file,
                    $alias
                )
            );
        }

        return $alias;
    }

    /**
     * @param array<mixed> $manifest
     */
    private function assets(array $manifest, string $file): ModuleAssets
    {
        $assets = $manifest['assets'] ?? null;

        if ($assets === null) {
            return new ModuleAssets();
        }

        if (! is_array($assets)) {
            throw new InvalidModuleManifestException(sprintf('"%s": the "assets" field must be an array.', $file));
        }

        $entries = [];
        foreach ((array) ($assets['entries'] ?? []) as $area => $files) {
            if (! is_string($area) || ! is_array($files)) {
                throw new InvalidModuleManifestException(
                    sprintf('"%s": asset entries are lists of files, keyed by area.', $file)
                );
            }

            foreach ($files as $asset) {
                if (! is_string($asset)) {
                    throw new InvalidModuleManifestException(sprintf('"%s": every asset entry is a path.', $file));
                }

                $entries[$area][] = ltrim($asset, '/');
            }
        }

        return new ModuleAssets(
            source: trim($this->string($assets, 'source', $file) ?? 'public', '/'),
            entries: $entries,
        );
    }

    /**
     * The paths a module scans for its strings instead of the default ones. Each stays inside the
     * module: the scanner writes what it finds into the module's own template, and a path leading
     * out of it would fill that template with somebody else's strings.
     *
     * @param array<mixed> $manifest
     */
    private function translations(array $manifest, string $file): ModuleTranslations
    {
        $translations = $manifest['translations'] ?? null;

        if ($translations === null) {
            return new ModuleTranslations();
        }

        if (! is_array($translations)) {
            throw new InvalidModuleManifestException(sprintf('"%s": the "translations" field must be an array.', $file));
        }

        $sources = $translations['sources'] ?? null;

        if ($sources === null) {
            return new ModuleTranslations();
        }

        if (! is_array($sources) || $sources === []) {
            throw new InvalidModuleManifestException(
                sprintf('"%s": "translations.sources" must list at least one path.', $file)
            );
        }

        $paths = [];
        foreach ($sources as $source) {
            $path = is_string($source) ? trim(str_replace('\\', '/', $source), '/') : '';

            if ($path === '' || in_array('..', explode('/', $path), true) || preg_match('~^[a-z]:~i', $path) === 1) {
                throw new InvalidModuleManifestException(
                    sprintf('"%s": every path of "translations.sources" lies inside the module, relative to it.', $file)
                );
            }

            $paths[] = $path;
        }

        return new ModuleTranslations($paths);
    }

    /**
     * @param array<mixed> $manifest
     */
    private function requirements(array $manifest, string $file): ModuleRequirements
    {
        $requires = $manifest['requires'] ?? null;

        if ($requires === null) {
            return new ModuleRequirements();
        }

        if (! is_array($requires)) {
            throw new InvalidModuleManifestException(sprintf('"%s": the "requires" field must be an array.', $file));
        }

        $modules = [];
        foreach ((array) ($requires['modules'] ?? []) as $key => $constraint) {
            if (! is_string($key) || ! is_string($constraint)) {
                throw new InvalidModuleManifestException(
                    sprintf('"%s": every required module maps a key to a version constraint.', $file)
                );
            }

            $modules[$key] = $constraint;
        }

        return new ModuleRequirements(
            php: $this->string($requires, 'php', $file),
            johncms: $this->string($requires, 'johncms', $file),
            modules: $modules,
        );
    }

    /**
     * What a module of the release leaves out: its namespace is registered in the root
     * composer.json, and repeating it here would mean two places to keep in step.
     *
     * @param array<mixed> $manifest
     */
    private function autoload(array $manifest, string $file): ModuleAutoload
    {
        $autoload = $manifest['autoload'] ?? null;

        if ($autoload === null) {
            return new ModuleAutoload();
        }

        if (! is_array($autoload)) {
            throw new InvalidModuleManifestException(sprintf('"%s": the "autoload" field must be an array.', $file));
        }

        $psr4 = [];
        foreach ((array) ($autoload['psr-4'] ?? []) as $prefix => $directory) {
            if (! is_string($prefix) || ! is_string($directory)) {
                throw new InvalidModuleManifestException(
                    sprintf('"%s": every psr-4 entry maps a namespace prefix to a directory.', $file)
                );
            }

            if (! str_ends_with($prefix, '\\')) {
                throw new InvalidModuleManifestException(
                    sprintf('"%s": the psr-4 prefix "%s" must end with a backslash.', $file, $prefix)
                );
            }

            $psr4[$prefix] = trim($directory, '/');
        }

        $files = [];
        foreach ((array) ($autoload['files'] ?? []) as $required) {
            if (! is_string($required)) {
                throw new InvalidModuleManifestException(sprintf('"%s": every autoload file is a path.', $file));
            }

            $files[] = ltrim($required, '/');
        }

        return new ModuleAutoload($psr4, $files);
    }

    /**
     * @param array<mixed> $manifest
     */
    private function string(array $manifest, string $field, string $file): ?string
    {
        $value = $manifest[$field] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidModuleManifestException(
                sprintf('"%s": the "%s" field must be a string.', $file, $field)
            );
        }

        return $value;
    }

    /**
     * @param array<mixed> $manifest
     */
    private function bool(array $manifest, string $field, string $file): bool
    {
        $value = $manifest[$field] ?? false;

        if (! is_bool($value)) {
            throw new InvalidModuleManifestException(
                sprintf('"%s": the "%s" field must be true or false.', $file, $field)
            );
        }

        return $value;
    }
}
