<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Johncms\Modules\Mail\Application\UseCases\CleanupUserChatsUseCase;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\MailMessageRepositoryInterface;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\EloquentContactRepository;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\EloquentDialogRepository;
use Johncms\Modules\Mail\Infrastructure\Persistence\Repository\EloquentMailMessageRepository;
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

    $services->set(MailMessageRepositoryInterface::class, EloquentMailMessageRepository::class)->public();
    $services->set(ContactRepositoryInterface::class, EloquentContactRepository::class)->public();
    $services->set(DialogRepositoryInterface::class, EloquentDialogRepository::class)->public();
    $services->set(LegacyMailImportRepositoryInterface::class, LegacyMailImportRepository::class)->autowire()->public();
};
