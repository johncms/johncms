<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Johncms\Modules\Mail\Application\UseCases\CleanupUserChatsUseCase;
use Johncms\Modules\Mail\Domain\Repository\BlocklistRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\RecipientRepositoryInterface;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\EloquentBlocklistRepository;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\EloquentDialogRepository;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\EloquentRecipientRepository;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\LegacyMailImportRepository;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();


    $services->load(
        'Johncms\\Modules\\Mail\\Application\\',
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

    $services->load(
        'Johncms\\Modules\\Mail\\Infrastructure\\',
        dirname(__DIR__) . '/src/Infrastructure'
    )
        ->autowire()
        ->autoconfigure();

    $services->set(CleanupUserChatsUseCase::class)->autowire()->tag('johncms.user_mail_cleanup');

    $services->set(BlocklistRepositoryInterface::class, EloquentBlocklistRepository::class)->public();
    $services->set(DialogRepositoryInterface::class, EloquentDialogRepository::class)->public();
    $services->set(RecipientRepositoryInterface::class, EloquentRecipientRepository::class);
    $services->set(LegacyMailImportRepositoryInterface::class, LegacyMailImportRepository::class)->autowire()->public();
};
