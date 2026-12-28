<?php

declare(strict_types=1);

namespace Johncms\Container;

use Johncms\Auth\Authentication\AuthenticatorInterface;
use Johncms\Auth\Authorization\AccessVoterInterface;
use Johncms\Auth\External\ExternalIdentityProviderInterface;
use Johncms\Auth\Authorization\PermissionProviderInterface;
use Johncms\Captcha\CaptchaProviderInterface;
use Johncms\Content\Embed\EmbedProviderInterface;
use Johncms\Content\Transformer\ContentTransformerInterface;
use Johncms\Database\Migrations\MigrationSourceProviderInterface;
use Johncms\Modules\ModuleRegistryFactory;
use Johncms\Notifications\SystemNotificationProviderInterface;
use Johncms\Sitemap\SitemapUrlProviderInterface;
use Johncms\Users\AvatarCatalogProviderInterface;
use Johncms\Users\VisitorPlaceProviderInterface;
use Johncms\Validator\RuleConstraintFactoryInterface;
use Johncms\View\CommentFeed\CommentFeedSourceInterface;
use Johncms\View\Dashboard\DashboardAttentionProviderInterface;
use Johncms\View\Dashboard\DashboardMetricProviderInterface;
use Johncms\EditorUploads\EditorUploadConsumerInterface;
use Johncms\Comments\CommentSubjectInterface;
use Johncms\Reactions\ReactionSubjectInterface;
use Johncms\View\Homepage\HomepageBlockProviderInterface;
use Johncms\View\Homepage\HomepageMetaProviderInterface;
use Johncms\View\Profile\AccountRowProviderInterface;
use Johncms\View\Profile\MemberListProviderInterface;
use Johncms\View\Profile\ProfileSectionProviderInterface;
use Johncms\View\Profile\PublicProfileProviderInterface;
use Johncms\View\Menu\MenuItemProviderInterface;
use Johncms\Security\HtmlPolicyProviderInterface;
use Psr\Container\ContainerInterface as PsrContainerInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\ExtensionInterface;

class PSRContainerFactory
{
    private static ?ContainerInterface $containerInstance = null;

    public function __invoke(): ContainerInterface
    {
        $cachePath = CACHE_PATH . 'container.php';
        if (CACHE_CONTAINER && file_exists($cachePath)) {
            require_once $cachePath;
            $container = new \ProjectServiceContainer();

            $container->set(PsrContainerInterface::class, $container);

            self::$containerInstance = $container;

            return $container;
        }

        $container = new ContainerBuilder();

        $this->registerExtensionPoints($container);
        $this->loadCoreServices($container);
        $this->loadModuleServices($container);
        $this->loadOverrideServices($container);

        $container->compile();

        if (CACHE_CONTAINER) {
            $dumper = new PhpDumper($container);
            file_put_contents(
                $cachePath,
                $dumper->dump(
                    [
                        'class'    => 'ProjectServiceContainer',
                        'as_files' => false,
                    ]
                )
            );
        }

        self::$containerInstance = $container;

        return $container;
    }

    public static function getContainer(): ContainerInterface
    {
        if (self::$containerInstance === null) {
            (new self())();
        }
        return self::$containerInstance;
    }

    /**
     * The extension points a module joins by implementing an interface: a way of identifying the
     * visitor, a rule about what is allowed, the permissions a module declares, the HTML policy
     * its own kind of content is cleaned by, the way visitors are told from bots, the two halves
     * of the content pipeline — a step that edits a rendered text and a media site whose links
     * become players — a directory of migrations the database is taken through, a line the module
     * puts into a menu, a console command, a group of addresses in the sitemap, the name of a page
     * of its own when the site says where a visitor is, something of the module waiting for a
     * signed-in visitor, a block of the home page, a line or a number on the dashboard of the panel,
     * the comments its visitors leave, a record whose editor pictures are tracked, an object
     * discussed through the comments of the core, a
     * catalogue of ready-made avatars, a function its templates call, a service the kernel clears between requests and a rule the validator can
     * be asked for.
     *
     * Registered on the builder rather than as an instanceof rule of a services file, because
     * such a rule only reaches the services declared in that same file. A module would have to
     * repeat it in its own services.php, and one that forgot would compile fine and simply never
     * be asked anything — a voter that never votes, permissions that never reach the editor, a
     * menu item nobody draws.
     */
    private function registerExtensionPoints(ContainerBuilder $container): void
    {
        $tags = [
            \Johncms\Checker\SystemCheckInterface::class => 'johncms.system_check',
            AuthenticatorInterface::class      => 'johncms.auth.authenticator',
            AccessVoterInterface::class        => 'johncms.auth.voter',
            PermissionProviderInterface::class => 'johncms.auth.permissions',
            ExternalIdentityProviderInterface::class => 'johncms.auth.external_provider',
            HtmlPolicyProviderInterface::class  => 'johncms.html_policy_provider',
            CaptchaProviderInterface::class     => 'johncms.captcha_provider',
            ContentTransformerInterface::class  => 'johncms.content_transformer',
            EmbedProviderInterface::class       => 'johncms.embed_provider',
            MigrationSourceProviderInterface::class => 'johncms.migration_source',
            MenuItemProviderInterface::class        => 'johncms.menu_provider',
            // The tag of Symfony itself: AddConsoleCommandPass below reads it.
            Command::class                          => 'console.command',
            \Johncms\Updates\DeclarationSynchronizerInterface::class => 'johncms.declaration_synchronizer',
            \Johncms\Updates\UpdateFollowUpInterface::class => 'johncms.update_follow_up',
            SitemapUrlProviderInterface::class      => 'johncms.sitemap_provider',
            VisitorPlaceProviderInterface::class    => 'johncms.visitor_place_provider',
            SystemNotificationProviderInterface::class => 'johncms.system_notification_provider',
            AvatarCatalogProviderInterface::class      => 'johncms.profile.avatar_catalog_provider',
            AccountRowProviderInterface::class          => 'johncms.profile.account_row_provider',
            ProfileSectionProviderInterface::class     => 'johncms.profile.section_provider',
            PublicProfileProviderInterface::class      => 'johncms.profile.public_provider',
            MemberListProviderInterface::class         => 'johncms.profile.member_list_provider',
            HomepageBlockProviderInterface::class      => 'johncms.homepage_block_provider',
            HomepageMetaProviderInterface::class       => 'johncms.homepage_meta_provider',
            DashboardAttentionProviderInterface::class => 'johncms.dashboard_attention_provider',
            DashboardMetricProviderInterface::class    => 'johncms.dashboard_metric_provider',
            CommentFeedSourceInterface::class          => 'johncms.comment_feed_source',
            EditorUploadConsumerInterface::class       => 'johncms.editor_upload_consumer',
            CommentSubjectInterface::class             => 'johncms.comment_subject',
            ReactionSubjectInterface::class            => 'johncms.reaction_subject',
            // The web environment. A template of mail or of the installer is served by an
            // environment of its own, and what belongs there is tagged by hand — see the
            // extensions at the end of services.php.
            ExtensionInterface::class               => 'johncms.twig_extension',
            ResetInterface::class                   => 'johncms.resettable',
            RuleConstraintFactoryInterface::class   => 'johncms.validator.rule_factory',
        ];

        foreach ($tags as $interface => $tag) {
            $container->registerForAutoconfiguration($interface)->addTag($tag);
        }

        // Lists the commands by #[AsCommand] and hands the console a loader that builds one only
        // when it is run — see ConsoleApplicationFactory. It has to see the tags autoconfiguration
        // applies, and those land during optimization, hence the stage it runs at.
        $container->addCompilerPass(new AddConsoleCommandPass(), PassConfig::TYPE_BEFORE_REMOVING);
    }

    private function loadCoreServices(ContainerBuilder $container): void
    {
        $container->set(PsrContainerInterface::class, $container);
        $loader = new PhpFileLoader(
            $container,
            new FileLocator(ROOT_PATH . 'system/config')
        );

        $loader->load('services.php');
    }

    /**
     * The services of the modules the registry loads — not of every directory lying in modules/.
     * A module that was switched off, or one merely dropped in and never installed, declares
     * nothing: its services would be built from tables that may not exist, and its controllers
     * would answer routes it does not have.
     */
    private function loadModuleServices(ContainerBuilder $container): void
    {
        foreach (ModuleRegistryFactory::registry()->enabled() as $manifest) {
            $file = $manifest->path . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'services.php';

            if (! is_file($file)) {
                continue;
            }

            $loader = new PhpFileLoader(
                $container,
                new FileLocator(\dirname($file))
            );

            $loader->load('services.php');
        }
    }

    private function loadOverrideServices(ContainerBuilder $container): void
    {
        if (! is_file(CONFIG_PATH . 'services.local.php')) {
            return;
        }

        $loader = new PhpFileLoader(
            $container,
            new FileLocator(CONFIG_PATH)
        );

        $loader->load('services.local.php');
    }
}
