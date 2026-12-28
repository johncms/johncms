<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Johncms\Modules\Profile\Application\Controllers\EditProfileController;
use Johncms\Modules\Profile\Application\Services\ProfileBreadcrumb;
use Johncms\Modules\Profile\Application\UseCases\GetAccountUseCase;
use Johncms\Modules\Profile\Application\UseCases\GetProfileSectionsUseCase;
use Johncms\Modules\Profile\Application\UseCases\GetPublicProfileUseCase;
use Johncms\Modules\Profile\Domain\Repository\IpHistoryRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\KarmaRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\ProfileActivityRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\GuestbookReadRepositoryInterface;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\Modules\Profile\Infrastructure\Persistence\Repository\EloquentIpHistoryRepository;
use Johncms\Modules\Profile\Infrastructure\Persistence\Repository\EloquentKarmaRepository;
use Johncms\Modules\Profile\Infrastructure\Persistence\Repository\EloquentProfileActivityRepository;
use Johncms\Modules\Profile\Infrastructure\Persistence\Repository\EloquentGuestbookReadRepository;
use Johncms\Modules\Profile\Infrastructure\Persistence\Repository\ProfileUserRepository;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();


    $services->load(
        'Johncms\\Modules\\Profile\\Application\\',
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
        'Johncms\\Modules\\Profile\\Infrastructure\\',
        dirname(__DIR__) . '/src/Infrastructure'
    )
        ->autowire()
        ->autoconfigure();

    $services->set(EditProfileController::class)->autowire()->public()
        ->arg('$avatarCatalogs', tagged_iterator('johncms.profile.avatar_catalog_provider'));
    $services->set(GetAccountUseCase::class)->autowire()->public()
        ->arg('$accountRowProviders', tagged_iterator('johncms.profile.account_row_provider'));
    $services->set(GetProfileSectionsUseCase::class)->autowire()->public()
        ->arg('$sectionProviders', tagged_iterator('johncms.profile.section_provider'));
    $services->set(GetPublicProfileUseCase::class)->autowire()->public()
        ->arg('$providers', tagged_iterator('johncms.profile.public_provider'));
    $services->set(ProfileBreadcrumb::class)->autowire()->public()
        ->arg('$memberLists', tagged_iterator('johncms.profile.member_list_provider'));

    $services->set(ProfileUserRepositoryInterface::class, ProfileUserRepository::class)->public();
    $services->set(GuestbookReadRepositoryInterface::class, EloquentGuestbookReadRepository::class)->public();
    $services->set(KarmaRepositoryInterface::class, EloquentKarmaRepository::class)->public();
    $services->set(IpHistoryRepositoryInterface::class, EloquentIpHistoryRepository::class)->public();
    $services->set(ProfileActivityRepositoryInterface::class, EloquentProfileActivityRepository::class)->public();
};
