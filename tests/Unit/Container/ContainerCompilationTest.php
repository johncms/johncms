<?php

declare(strict_types=1);

namespace Tests\Unit\Container;

use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\Authorization\StaffTitles;
use Johncms\Auth\Authorization\Voters\BanVoter;
use Johncms\Auth\CurrentUser;
use Johncms\Console\Commands\TwigLintCommand;
use Johncms\Container\PSRContainerFactory;
use Johncms\Http\CookieQueue;
use Johncms\Modules\Admin\Application\Services\AdminPermissions;
use Johncms\Modules\Consent\Application\View\CookieBannerExtension;
use Johncms\Modules\Downloads\Application\Services\DownloadCategoryPathService;
use Johncms\Modules\Collections\Application\Services\CollectionStructureMemo;
use Johncms\Modules\Collections\Application\Console\RebuildCollectionSearchCommand;
use Johncms\Modules\Forum\Application\Services\ForumSectionPathService;
use Johncms\Modules\Forum\Application\Services\ForumSectionPaths;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\News\Application\Sitemap\NewsUrlsProvider;
use Johncms\View\Twig\Extension\MailExtension;
use Johncms\Http\Environment;
use Johncms\Http\Session;
use Johncms\Database\QueryLogReset;
use Johncms\NavChain;
use Johncms\Security\FileRequestRateLog;
use Johncms\Seo\AlternateLinks;
use Johncms\Seo\StructuredData;
use Johncms\Smilies\SmiliesMap;
use Johncms\Smilies\SmiliesRenderer;
use Johncms\Users\PublicProfiles;
use Johncms\View\Menu\MenuRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use ReflectionClass;

/**
 * Guards the container definitions themselves.
 *
 * Every class under system/src and the module src directories is autowired by a directory-wide
 * load(), so a new class with a scalar constructor argument (an exception, a DTO) breaks the
 * compilation of the whole container and takes the site down. Nothing else in the gate catches
 * that: the code is valid PHP, passes the coding standard, static analysis and every other test.
 *
 * Relies on CACHE_CONTAINER being false (config/constants.php): with a dumped container the
 * factory would return the cached one and nothing would be compiled.
 *
 * Stays in the unit suite on purpose: it needs no database, so a broken definition fails here,
 * long before a functional test boots the application around it.
 */
final class ContainerCompilationTest extends TestCase
{
    private ?ContainerInterface $previousInstance = null;

    protected function setUp(): void
    {
        $this->previousInstance = $this->containerInstanceProperty()->getValue();
    }

    protected function tearDown(): void
    {
        // The factory writes the built container into a private static property. Restore it,
        // otherwise this test would leave a fully built container behind for every later test.
        $this->containerInstanceProperty()->setValue(null, $this->previousInstance);
    }

    public function testTheServiceContainerCompiles(): void
    {
        $container = (new PSRContainerFactory())();

        self::assertInstanceOf(ContainerInterface::class, $container);
    }

    public function testTheResettableServicesAreTheRequestScopedOnesOnly(): void
    {
        // The kernel resets every service tagged johncms.resettable before it serves a request,
        // and iterating that tag builds all of them. The tag comes from an instanceof rule on
        // ResetInterface, which Symfony's console application implements too — tagging it would
        // build the whole CLI application, commands included, on every HTTP request. Hence its
        // definition sits before that rule in services.php, which this test guards.
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $tagged = array_keys($container->findTaggedServiceIds('johncms.resettable'));
        sort($tagged);

        self::assertSame(
            [
                StaffTitles::class,
                BanVoter::class,
                CurrentUser::class,
                // Empties the query log of the developer panel for the next page.
                QueryLogReset::class,
                CookieQueue::class,
                Environment::class,
                Session::class,
                // Remembers what one request has read about the structure of collections.
                CollectionStructureMemo::class,
                // Remembers the paths of the categories of the downloads for one request.
                DownloadCategoryPathService::class,
                // Remembers the paths of the sections of the forum for one request.
                ForumSectionPathService::class,
                // Holds every section of the forum and its address for one request.
                ForumSectionPaths::class,
                // Remembers the paths of the sections of the library for one request.
                LibraryCategoryPathService::class,
                NavChain::class,
                // Shares the five-minute sample between the count and the list in one request.
                FileRequestRateLog::class,
                // Holds the translations of one page.
                AlternateLinks::class,
                // Holds the JSON-LD nodes the controller added to one page.
                StructuredData::class,
                // The map of the smilies and what is drawn of it, changed in the panel.
                SmiliesMap::class,
                SmiliesRenderer::class,
                // Remembers whose profiles are open to guests: a member may close theirs any time.
                PublicProfiles::class,
                // Holds the menu items this visitor may open, which is a fact about one request.
                MenuRegistry::class,
            ],
            $tagged
        );
    }

    /**
     * A module joins an extension point by implementing an interface, and the tag is applied by
     * registerForAutoconfiguration() in the factory. As an instanceof rule of the core services
     * file it reached the core alone: a permission declared by a module compiled fine and never
     * appeared in the role editor, which is exactly what happened once.
     */
    public function testAPermissionDeclaredByAModuleIsCollectedToo(): void
    {
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $providers = array_keys($container->findTaggedServiceIds('johncms.auth.permissions'));

        self::assertContains(CorePermissions::class, $providers);
        self::assertContains(AdminPermissions::class, $providers);
    }

    /**
     * The same tag applied twice — once by an instanceof rule, once by autoconfiguration — would
     * put the service into its tagged iterator twice, and every voter would vote twice.
     */
    public function testTheExtensionPointsAreTaggedOnce(): void
    {
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $tags = [
            'johncms.auth.voter',
            'johncms.auth.permissions',
            'johncms.auth.authenticator',
            'console.command',
            'johncms.sitemap_provider',
            'johncms.visitor_place_provider',
            'johncms.system_notification_provider',
            'johncms.homepage_block_provider',
            'johncms.system_check',
            'johncms.twig_extension',
            'johncms.resettable',
            'johncms.validator.rule_factory',
        ];

        foreach ($tags as $tag) {
            foreach ($container->findTaggedServiceIds($tag) as $id => $attributes) {
                self::assertCount(1, $attributes, $id . ' carries ' . $tag . ' more than once');
            }
        }
    }

    /**
     * A console command and a group of sitemap addresses are extension points like a permission:
     * the module implements the interface and the tag is applied by autoconfiguration. Before
     * that, every module shipping a command repeated an instanceof rule in its own services.php —
     * five of the six that carried it had no command at all, and the one that did would have lost
     * its command the day somebody tidied the line away.
     */
    public function testACommandAndASitemapProviderDeclaredByAModuleAreCollectedToo(): void
    {
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        self::assertContains(
            RebuildCollectionSearchCommand::class,
            array_keys($container->findTaggedServiceIds('console.command'))
        );
        self::assertContains(
            NewsUrlsProvider::class,
            array_keys($container->findTaggedServiceIds('johncms.sitemap_provider'))
        );
    }

    /**
     * The console lists its commands without building them and builds only the one it runs. A
     * command built ahead of time builds whatever it depends on, the connection to the database
     * included, and then no command works where there is no database — twig:lint and cache:clear
     * among them, and CI runs the first one exactly there.
     */
    public function testTheConsoleBuildsNoCommandUntilOneIsRun(): void
    {
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $application = $container->get(Application::class);
        self::assertInstanceOf(Application::class, $application);
        $application->all();

        $commands = array_keys($container->findTaggedServiceIds('console.command'));
        self::assertContains(TwigLintCommand::class, $commands);

        foreach ($commands as $id) {
            self::assertFalse($container->initialized($id), $id . ' was built before anything ran it');
        }
    }

    /**
     * A definition that names its class without the arguments its constructor requires compiles
     * fine and fails only when something asks for the service — on the page that needs it. The
     * usual way to get one is a set() line after a load() of the same directory: it replaces the
     * autowired definition with a bare one.
     */
    public function testEveryServiceIsGivenTheArgumentsItsConstructorRequires(): void
    {
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $short = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $definition->getClass();

            if (
                $class === null
                || $definition->isAbstract()
                || $definition->isSynthetic()
                || $definition->getFactory() !== null
                || ! class_exists($class)
            ) {
                continue;
            }

            $constructor = (new ReflectionClass($class))->getConstructor();

            if ($constructor !== null && count($definition->getArguments()) < $constructor->getNumberOfRequiredParameters()) {
                $short[] = $id;
            }
        }

        self::assertSame([], $short, 'These services are built without the arguments they require.');
    }

    /**
     * Twig has three environments here, and autoconfiguration knows only the web one: every
     * extension is tagged for it, and what belongs to mail or to the installer says so by hand.
     * MailExtension belongs to mail alone — a message is read outside the site and prints
     * absolute addresses — so it opts out of autoconfiguration, and this is what says it stayed
     * out.
     */
    public function testTheMailTwigExtensionStaysOutOfTheWebEnvironment(): void
    {
        $container = (new PSRContainerFactory())();
        self::assertInstanceOf(ContainerBuilder::class, $container);

        $web = array_keys($container->findTaggedServiceIds('johncms.twig_extension'));

        self::assertNotContains(MailExtension::class, $web);
        self::assertContains(
            MailExtension::class,
            array_keys($container->findTaggedServiceIds('johncms.twig_extension.mail'))
        );
        // And the other direction: an extension a module ships reaches the pages without the
        // module tagging it.
        self::assertContains(CookieBannerExtension::class, $web);
    }

    private function containerInstanceProperty(): \ReflectionProperty
    {
        return (new ReflectionClass(PSRContainerFactory::class))->getProperty('containerInstance');
    }
}
