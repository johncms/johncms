<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Johncms\Modules\Library\Application\Services\ArticleMetaDescription;
use Johncms\Modules\Library\Application\Services\ArticleStructuredData;
use Johncms\Modules\Library\Application\Services\ArticleTextRenderer;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;
use Johncms\Modules\Library\Infrastructure\Config\LocalLibrarySettingsRepository;
use Johncms\Modules\Library\Infrastructure\Persistence\Repository\LibrarySectionRepository;
use Johncms\Modules\Library\Infrastructure\Persistence\Repository\LibraryTextRepository;
use Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverStorage;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->load(
        'Johncms\\Modules\\Library\\Application\\',
        dirname(__DIR__) . '/src/Application'
    )
        ->exclude(
            [
                dirname(__DIR__) . '/src/Application/Services',
                dirname(__DIR__) . '/src/Application/DTO',
                dirname(__DIR__) . '/src/Application/Exceptions',
                // A value read once per page, built by LibrarySectionTreeReader.
                dirname(__DIR__) . '/src/Application/Sections/LibrarySectionTree.php',
            ]
        )
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(ArticleTextRenderer::class)->autowire()->public();
    $services->set(ArticleMetaDescription::class)->autowire()->public();
    $services->set(ArticleStructuredData::class)->autowire()->public();
    // autoconfigure() tags it as resettable, so the paths it remembers do not outlive the request.
    $services->set(LibraryCategoryPathService::class)->autowire()->autoconfigure()->public();
    $services->set(LibraryArticlePathService::class)->autowire()->public();
    $services->set(LibrarySlugService::class)->autowire()->public();
    // The Services directory is not loaded as a whole, so the provider of the permissions is
    // registered by hand; autoconfigure() is what puts the tag of the extension point on it.
    $services->set(LibraryPermissions::class)->autowire()->autoconfigure();

    $services->load(
        'Johncms\\Modules\\Library\\Infrastructure\\',
        dirname(__DIR__) . '/src/Infrastructure'
    )
        ->autowire()
        ->autoconfigure();

    // Fetched at runtime with di() by classes the container does not build — an Eloquent
    // model, a legacy service, an installer. A private definition is inlined into its
    // consumers when the container is compiled and then no longer answers to a name, so
    // asking for it takes the page down; public keeps it in the container.
    $services->set(LibraryCoverStorage::class)->autowire()->public();
    $services->alias(ArticleCoversInterface::class, LibraryCoverStorage::class);

    $services->set(LibrarySectionRepositoryInterface::class, LibrarySectionRepository::class)->public();
    $services->set(LibrarySettingsRepositoryInterface::class, LocalLibrarySettingsRepository::class)->autowire()->public();
    $services->set(LibraryTextRepositoryInterface::class, LibraryTextRepository::class)->public();
};
