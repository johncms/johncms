<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Johncms\Modules\Help\Infrastructure\Persistence\Repository\AvatarCatalogRepository;
use Johncms\Modules\Help\Infrastructure\Storage\AvatarCatalogStorage;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->load(
        'Johncms\\Modules\\Help\\Application\\',
        dirname(__DIR__) . '/src/Application'
    )
        ->exclude(
            [
                dirname(__DIR__) . '/src/Application/DTO',
                dirname(__DIR__) . '/src/Application/Exceptions',
            ]
        )
        ->autowire()
        ->autoconfigure()
        ->public();

    $services->set(AvatarCatalogRepositoryInterface::class, AvatarCatalogRepository::class)->public();
    $services->set(AvatarFilesInterface::class, AvatarCatalogStorage::class)->autowire()->public();
};
