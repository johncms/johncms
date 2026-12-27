<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules;

use Johncms\Auth\Authorization\DefaultPermissionsApplier;
use Johncms\Auth\Authorization\RolePermissionPurger;
use Johncms\Database\Migrations\MigrationRunnerInterface;
use Johncms\Modules\Manifest\ModuleManifest;
use Throwable;

/**
 * The five things that can be done to a module, and the only place they are done.
 *
 * Files on disk are somebody else's business — Composer put them there, or an archive, or a person
 * over FTP. What happens here is everything else: the record that the site keeps, the migrations,
 * the hooks of the module, and the caches that would otherwise still describe the previous set of
 * modules.
 *
 * Uninstalling and removing files are deliberately separate. The module has to be asked to clean
 * up while it is still loaded — afterwards its classes are gone and there is nobody left to ask.
 */
final readonly class ModuleInstallService
{
    public function __construct(
        private ModuleRegistry $registry,
        private ModuleRepositoryInterface $modules,
        private ModuleStateStore $state,
        private MigrationRunnerInterface $migrator,
        private ModuleCacheInvalidator $cache,
        private ModuleAssetPublisher $assets,
        private RolePermissionPurger $permissions,
        private DefaultPermissionsApplier $defaultPermissions,
        private \Johncms\Updates\SystemUpdateLock $updateLock,
        private \Johncms\Updates\ModuleUpdateFinisherInterface $finisher,
        private \Johncms\Updates\SystemUpdateStateInterface $completion,
        private ModuleCompatibilityChecker $compatibility = new ModuleCompatibilityChecker(),
    ) {
    }

    public function install(string $key, bool $withDemoData = false): ModuleOperationResult
    {
        return $this->operate($key, fn (): ModuleOperationResult => $this->installModule($key, $withDemoData));
    }

    public function enable(string $key): ModuleOperationResult
    {
        return $this->operate($key, fn (): ModuleOperationResult => $this->enableModule($key));
    }

    public function update(string $key): ModuleOperationResult
    {
        return $this->operate($key, fn (): ModuleOperationResult => $this->updateModule($key));
    }

    public function disable(string $key): ModuleOperationResult
    {
        return $this->operate($key, fn (): ModuleOperationResult => $this->disableModule($key), false);
    }

    public function uninstall(string $key, bool $purge = false): ModuleOperationResult
    {
        return $this->operate($key, fn (): ModuleOperationResult => $this->uninstallModule($key, $purge), false);
    }

    /** @param callable(): ModuleOperationResult $operation */
    private function operate(string $key, callable $operation, bool $finish = true): ModuleOperationResult
    {
        $result = new ModuleOperationResult();
        try {
            $result = $this->updateLock->run(function () use ($operation, $key, $finish): ModuleOperationResult {
                $result = $operation();
                if ($finish && $result->isSuccessful()) {
                    $this->completion->begin($key);
                }
                return $result;
            });
            if ($finish && $result->isSuccessful()) {
                if (isset($this->registry->enabled()[$key])) {
                    // The child obtains the same lock and boots with the changed module set.
                    // Until it succeeds the durable marker keeps the module pending.
                    $this->finisher->finish($key);
                    $result->done(ModuleMessage::translatable('synchronize declarations and complete the update'));
                } else {
                    $result->skipped(ModuleMessage::translatable('complete the update'), ModuleMessage::translatable('the module will be synchronized when enabled'));
                }
            }
        } catch (Throwable $exception) {
            return $result->failed(ModuleMessage::translatable('complete the module operation'), ModuleMessage::verbatim($exception->getMessage()));
        }
        return $result;
    }

    private function installModule(string $key, bool $withDemoData = false): ModuleOperationResult
    {
        $result = new ModuleOperationResult();

        $manifest = $this->modules->find($key);
        if ($manifest === null) {
            return $result->failed(ModuleMessage::translatable('find the module'), ModuleMessage::translatable('There is no module "%s" in the modules directory.', $key));
        }

        $record = $this->state->find($key);
        if ($record?->installed === true && ! $record->installing) {
            return $result->failed(ModuleMessage::translatable('install the module'), ModuleMessage::translatable('The module "%s" is already installed.', $key));
        }

        $problem = $this->refusalToLoad($manifest);
        if ($problem !== null) {
            return $result->failed(ModuleMessage::translatable('check the requirements'), $problem);
        }

        // Recorded before the migrations, because a module's migrations are found through a record
        // saying it is installed — and recorded as unfinished, so that a failure halfway leaves a
        // module the site does not load rather than one whose routes answer out of half a schema.
        // Running install again is what finishes it, which is why the guard above lets it through.
        $records = $this->state->all();
        $records[$key] = $record?->with(installing: true) ?? new ModuleStateRecord(
            key: $key,
            alias: $manifest->alias,
            version: $manifest->version,
            installedAt: time(),
            installing: true,
        );

        try {
            $this->state->save($records);
            $this->registry->forget();
            $result->done(ModuleMessage::translatable('record the module'), ModuleMessage::translatable('alias "%s"', $manifest->alias));

            // The classes of the module have to be reachable before its migrations and its
            // installer run: the autoloader of the boot knew nothing about this module.
            ModuleAutoloader::instance()?->registerModule($manifest);

            $applied = $this->migrator->run($manifest->alias);
            $result->done(ModuleMessage::translatable('run the migrations'), ModuleMessage::translatable('%d applied', count($applied)));

            $this->installer($manifest)?->install();
            $result->done(ModuleMessage::translatable('run the installer of the module'));

            // The module works from here on: its tables are there and it has been asked to set
            // itself up. What follows can fail without making it unusable, so the mark comes off
            // now rather than at the end.
            $this->write($key, $records[$key]->with(installing: false));
            $result->done(ModuleMessage::translatable('finish the installation'));

            $this->publishAssets($manifest, $result);
            $this->grantDefaultPermissions($result);

            if ($withDemoData) {
                $this->installer($manifest)?->installDemoData();
                $result->done(ModuleMessage::translatable('install the demo data'));
            }
        } catch (Throwable $exception) {
            return $result->failed(ModuleMessage::translatable('install the module'), ModuleMessage::verbatim($exception->getMessage()));
        } finally {
            $this->cache->invalidate();
        }

        return $result;
    }

    private function enableModule(string $key): ModuleOperationResult
    {
        $result = new ModuleOperationResult();

        $record = $this->state->find($key);
        $manifest = $this->modules->find($key);

        if ($manifest === null || $record?->installed !== true) {
            return $result->failed(ModuleMessage::translatable('switch the module on'), ModuleMessage::translatable('The module "%s" is not installed.', $key));
        }

        if ($record->installing) {
            return $result->failed(ModuleMessage::translatable('switch the module on'), $this->unfinished($key));
        }

        if ($record->enabled) {
            return $result->skipped(ModuleMessage::translatable('switch the module on'), ModuleMessage::translatable('The module "%s" is already switched on.', $key));
        }

        $problem = $this->refusalToLoad($manifest);
        if ($problem !== null) {
            return $result->failed(ModuleMessage::translatable('check the requirements'), $problem);
        }

        $this->write($key, $record->with(enabled: true));
        $result->done(ModuleMessage::translatable('switch the module on'));

        $this->publishAssets($manifest, $result);

        return $result;
    }

    private function disableModule(string $key): ModuleOperationResult
    {
        $result = new ModuleOperationResult();

        $record = $this->state->find($key);
        $manifest = $this->modules->find($key);

        if ($manifest === null || $record?->installed !== true) {
            return $result->failed(ModuleMessage::translatable('switch the module off'), ModuleMessage::translatable('The module "%s" is not installed.', $key));
        }

        if ($record->installing) {
            return $result->failed(ModuleMessage::translatable('switch the module off'), $this->unfinished($key));
        }

        if ($manifest->system) {
            return $result->failed(ModuleMessage::translatable('switch the module off'), ModuleMessage::translatable('"%s" is a system module and cannot be switched off.', $key));
        }

        $dependents = $this->dependentsOf($key, $this->registry->enabled());
        if ($dependents !== []) {
            return $result->failed(
                ModuleMessage::translatable('switch the module off'),
                ModuleMessage::translatable('"%s" is needed by: %s. Switch those off first.', $key, implode(', ', $dependents))
            );
        }

        if (! $record->enabled) {
            return $result->skipped(ModuleMessage::translatable('switch the module off'), ModuleMessage::translatable('The module "%s" is already switched off.', $key));
        }

        $this->write($key, $record->with(enabled: false));
        $result->done(ModuleMessage::translatable('switch the module off'), ModuleMessage::translatable('its tables and data are untouched'));

        $this->assets->unpublish($record->alias);
        $result->done(ModuleMessage::translatable('take its assets out of the document root'));

        return $result;
    }

    /**
     * Run after the files of a module have been replaced with a newer version.
     */
    private function updateModule(string $key): ModuleOperationResult
    {
        $result = new ModuleOperationResult();

        $manifest = $this->modules->find($key);
        $record = $this->state->find($key);

        if ($manifest === null || $record?->installed !== true) {
            return $result->failed(ModuleMessage::translatable('update the module'), ModuleMessage::translatable('The module "%s" is not installed.', $key));
        }

        if ($record->installing) {
            return $result->failed(ModuleMessage::translatable('update the module'), $this->unfinished($key));
        }

        if ($manifest->alias !== $record->alias) {
            return $result->failed(
                ModuleMessage::translatable('update the module'),
                ModuleMessage::translatable(
                    'The module now calls itself "%s" and was installed as "%s". The alias names its migrations and its templates and cannot change.',
                    $manifest->alias,
                    $record->alias
                )
            );
        }

        $problem = $this->refusalToLoad($manifest);
        if ($problem !== null) {
            return $result->failed(ModuleMessage::translatable('check the requirements'), $problem);
        }

        $to = $manifest->version ?? CMS_VERSION;

        try {
            $applied = $this->migrator->run($record->alias);
            $result->done(ModuleMessage::translatable('run the migrations'), ModuleMessage::translatable('%d applied', count($applied)));


            $this->publishAssets($manifest, $result);
            $this->grantDefaultPermissions($result);

            $this->write($key, $record->with(version: $manifest->version));
            $result->done(ModuleMessage::translatable('record the new version'), ModuleMessage::verbatim($to));
        } catch (Throwable $exception) {
            return $result->failed(ModuleMessage::translatable('update the module'), ModuleMessage::verbatim($exception->getMessage()));
        } finally {
            $this->cache->invalidate();
        }

        return $result;
    }

    /**
     * Takes the module off this site. Its files stay where they are.
     *
     * @param bool $purge Also undo its migrations, which is what actually deletes its data.
     */
    private function uninstallModule(string $key, bool $purge = false): ModuleOperationResult
    {
        $result = new ModuleOperationResult();

        $manifest = $this->modules->find($key);
        $record = $this->state->find($key);

        if ($record?->installed !== true) {
            return $result->failed(ModuleMessage::translatable('uninstall the module'), ModuleMessage::translatable('The module "%s" is not installed.', $key));
        }

        if ($manifest?->system === true) {
            return $result->failed(ModuleMessage::translatable('uninstall the module'), ModuleMessage::translatable('"%s" is a system module and cannot be removed.', $key));
        }

        $dependents = $this->dependentsOf($key, $this->registry->installed());
        if ($dependents !== []) {
            return $result->failed(
                ModuleMessage::translatable('uninstall the module'),
                ModuleMessage::translatable('"%s" is needed by: %s. Remove those first.', $key, implode(', ', $dependents))
            );
        }

        // Refuse before anything happens rather than stop halfway: a module rolled back to the
        // middle of its own history leaves a schema nobody can describe.
        if ($purge) {
            $irreversible = $this->migrator->irreversible($record->alias);
            if ($irreversible !== []) {
                $names = array_map(static fn ($file): string => $file->name, $irreversible);

                return $result->failed(
                    ModuleMessage::translatable('undo the migrations'),
                    ModuleMessage::translatable(
                        'The module does not say how to undo %s. Its data can only be removed by hand.',
                        implode(', ', $names)
                    )
                );
            }
        }

        try {
            $this->installer($manifest)?->uninstall();
            $result->done(ModuleMessage::translatable('run the uninstaller of the module'));

            if ($purge) {
                $rolledBack = $this->migrator->rollback($record->alias, all: true);
                $result->done(ModuleMessage::translatable('undo the migrations'), ModuleMessage::translatable('%d rolled back', count($rolledBack)));
            } else {
                $result->skipped(ModuleMessage::translatable('undo the migrations'), ModuleMessage::translatable('the tables and the data of the module are kept'));
            }

            $this->assets->unpublish($record->alias);
            $result->done(ModuleMessage::translatable('take its assets out of the document root'));

            // While the module is still loaded: its permission providers are what says which
            // permissions are its own, and in a moment there will be nobody left to ask.
            if ($purge && $manifest !== null) {
                $revoked = $this->permissions->purge($manifest);
                $revoked === 0
                    ? $result->skipped(ModuleMessage::translatable('take back its permissions'), ModuleMessage::translatable('no role held any'))
                    : $result->done(ModuleMessage::translatable('take back its permissions'), ModuleMessage::translatable('%d grants, backed up first', $revoked));
            } else {
                $result->skipped(
                    ModuleMessage::translatable('take back its permissions'),
                    ModuleMessage::translatable('kept, like the data — they come back with the module')
                );
            }

            $records = $this->state->all();
            unset($records[$key]);
            $this->state->save($records);
            $this->registry->forget();
            $result->done(ModuleMessage::translatable('forget the module'));
        } catch (Throwable $exception) {
            return $result->failed(ModuleMessage::translatable('uninstall the module'), ModuleMessage::verbatim($exception->getMessage()));
        } finally {
            $this->cache->invalidate();
        }

        return $result;
    }

    /**
     * Gives the built-in roles the default permissions they have never been given.
     *
     * Only adds, and only what the container knows about: the services of a module installed a
     * moment ago were not there when it was compiled, so its own permissions arrive on the next
     * run — which is why `system:update` exists and why the documentation says to run it after
     * installing a module.
     */
    private function grantDefaultPermissions(ModuleOperationResult $result): void
    {
        $granted = $this->defaultPermissions->apply();

        $granted === []
            ? $result->skipped(ModuleMessage::translatable('grant the default permissions'), ModuleMessage::translatable('run system:update once the module is loaded'))
            : $result->done(ModuleMessage::translatable('grant the default permissions'), ModuleMessage::translatable('%d roles updated', count($granted)));
    }

    /**
     * Copies what the module ships into the document root. A module without assets is not a
     * failure — most have none.
     */
    private function publishAssets(ModuleManifest $manifest, ModuleOperationResult $result): void
    {
        $published = $this->assets->publish($manifest);

        $published === 0
            ? $result->skipped(ModuleMessage::translatable('publish the assets'), ModuleMessage::translatable('the module ships none'))
            : $result->done(ModuleMessage::translatable('publish the assets'), ModuleMessage::translatable('%d files', $published));
    }

    /**
     * The modules among the given ones that would stop working without this one.
     *
     * Switching off asks about the enabled ones: a module that is off already has nothing left to
     * break, and it cannot be switched on again before what it requires. Uninstalling asks about
     * everything installed, because a module that is off still has tables that may refer to this one.
     *
     * @param array<string, ModuleManifest> $modules
     * @return list<string>
     */
    private function dependentsOf(string $key, array $modules): array
    {
        return (new ModuleDependencyGraph($modules))->dependentsOf($key);
    }

    /**
     * What to say about a module whose installation was begun and never finished.
     *
     * Switching such a module on or updating it would be building on a schema nobody can describe.
     * Uninstalling is deliberately not refused: it is the way out when installing again cannot
     * fix whatever stopped it.
     */
    private function unfinished(string $key): ModuleMessage
    {
        return ModuleMessage::translatable(
            'The installation of "%s" did not finish. Install it again, or uninstall it.',
            $key
        );
    }

    /**
     * Why this module may not be loaded here, if it may not.
     */
    private function refusalToLoad(ModuleManifest $manifest): ?ModuleMessage
    {
        $holder = $this->registry->reservedHolderOf($manifest->alias);
        if ($holder !== null) {
            return ModuleMessage::translatable('The alias "%s" is reserved: it names %s.', $manifest->alias, $holder);
        }

        foreach ($this->registry->states() as $state) {
            if ($state->key !== $manifest->key && $state->alias === $manifest->alias && $state->manifest !== null) {
                return ModuleMessage::translatable('The alias "%s" is already held by the module "%s".', $manifest->alias, $state->key);
            }
        }

        $loaded = [];
        foreach ($this->registry->enabled() as $key => $enabled) {
            $record = $this->state->find($key);
            // The recorded version is what this site actually installed; the manifest may already
            // be a newer one lying on disk and waiting for module:update.
            $version = $record !== null ? $record->version : $enabled->version;
            $loaded[$key] = $version ?? CMS_VERSION;
        }

        return $this->compatibility->check($manifest, $loaded);
    }

    private function write(string $key, ModuleStateRecord $record): void
    {
        $records = $this->state->all();
        $records[$key] = $record;

        $this->state->save($records);
        $this->registry->forget();
        $this->cache->invalidate();
    }

    /**
     * The installer class of a module, if it ships one. Named by convention — the same convention
     * that has always applied: <Namespace>\Install\Installer.
     */
    private function installer(?ModuleManifest $manifest): ?Installer
    {
        if ($manifest === null) {
            return null;
        }

        return (new ModuleInstallerFactory())->create($manifest);
    }
}
