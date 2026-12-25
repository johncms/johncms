<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Johncms\Modules\Forum\Domain\Repository\ForumAdminRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumAuthorRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumConfigRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumSectionRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumSearchHistoryRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumSearchRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumStructureRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumUnreadRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumVoteRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumWhoRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\HiddenForumRepositoryInterface;
use Johncms\Modules\Forum\Domain\Storage\ForumAttachmentStorageInterface;
use Johncms\Modules\Forum\Infrastructure\Config\FileSystemForumConfigRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumAdminRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumAuthorRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumFileRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumMessageRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumSectionRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumSearchHistoryRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumSearchRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumStructureRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumTopicRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumUnreadRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumVoteRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\ForumWhoRepository;
use Johncms\Modules\Forum\Infrastructure\Persistence\Repository\HiddenForumRepository;
use Johncms\Modules\Forum\Infrastructure\Storage\ForumAttachmentStorage;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->load(
        'Johncms\\Modules\\Forum\\Application\\',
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
        'Johncms\\Modules\\Forum\\Infrastructure\\',
        dirname(__DIR__) . '/src/Infrastructure'
    )
        ->autowire()
        ->autoconfigure();

    // Fetched at runtime with di() by classes the container does not build — an Eloquent
    // model, a legacy service, an installer. A private definition is inlined into its
    // consumers when the container is compiled and then no longer answers to a name, so
    // asking for it takes the page down; public keeps it in the container.
    $services->set(ForumAttachmentStorage::class)->autowire()->public();
    $services->alias(ForumAttachmentStorageInterface::class, ForumAttachmentStorage::class)->public();

    $services->set(ForumAuthorRepositoryInterface::class, ForumAuthorRepository::class)->public();
    $services->set(ForumMessageRepositoryInterface::class, ForumMessageRepository::class)->public();
    $services->set(ForumFileRepositoryInterface::class, ForumFileRepository::class)->public();
    $services->set(ForumSectionRepositoryInterface::class, ForumSectionRepository::class)->public();
    $services->set(ForumSearchRepositoryInterface::class, ForumSearchRepository::class)->autowire()->public();
    $services->set(ForumSearchHistoryRepositoryInterface::class, ForumSearchHistoryRepository::class)->autowire()->public();
    $services->set(ForumTopicRepositoryInterface::class, ForumTopicRepository::class)->public();
    $services->set(ForumUnreadRepositoryInterface::class, ForumUnreadRepository::class)->public();
    $services->set(ForumVoteRepositoryInterface::class, ForumVoteRepository::class)->public();
    $services->set(ForumWhoRepositoryInterface::class, ForumWhoRepository::class)->public();

    // The screens of the admin panel.
    $services->set(ForumAdminRepositoryInterface::class, ForumAdminRepository::class)->public();
    $services->set(ForumConfigRepositoryInterface::class, FileSystemForumConfigRepository::class)->public();
    $services->set(ForumStructureRepositoryInterface::class, ForumStructureRepository::class)->public();
    $services->set(HiddenForumRepositoryInterface::class, HiddenForumRepository::class)->public();
};
