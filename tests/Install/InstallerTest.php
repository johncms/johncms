<?php

declare(strict_types=1);

namespace Tests\Install;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Tests\Support\FunctionalDatabase;

/**
 * The installer, end to end: a site built from a fresh checkout through the pages a visitor fills
 * in, then opened by the administrator the installer created.
 *
 * The installer writes the configuration of the site into config/autoload and ends its steps with
 * exit, so it cannot run inside the process of PHPUnit, nor in a checkout that is a site already.
 * It runs under the built-in server of PHP instead, in a checkout without database.local.php and
 * system.local.php — the way CI has one — against the MySQL database TEST_DATABASE_URL names,
 * which it drops and creates anew. Elsewhere the test skips itself.
 *
 * The server is limited the way a shared hosting is: functions disabled, open_basedir set.
 */
final class InstallerTest extends TestCase
{
    private const string PASSWORD = 'installer-test-password';

    /** What the installer writes into config/autoload, and the test removes when it is done. */
    private const array WRITTEN = ['database.local.php', 'system.local.php', 'modules.local.php'];

    /** What makes a checkout a site, and the installer refuse to run. */
    private const array INSTALLED = ['database.local.php', 'system.local.php'];

    /** What free and shared hostings take away. Calling a disabled function is an Error in PHP 8. */
    private const array DISABLED_FUNCTIONS = [
        'checkdnsrr', 'curl_multi_exec', 'disk_free_space', 'disk_total_space', 'exec', 'passthru', 'popen',
        'proc_open', 'set_time_limit', 'shell_exec', 'symlink', 'system',
    ];

    /** @var resource|null */
    private static $server = null;

    private static string $address = '';

    private static string $log = '';

    /** @var list<string> */
    private static array $existing = [];

    private HttpClientInterface $http;

    /** @var array<string, string> */
    private array $cookies = [];

    public static function setUpBeforeClass(): void
    {
        $database = FunctionalDatabase::fromEnvironment();

        if (! $database->isMysql()) {
            self::markTestSkipped(sprintf(
                'The installer sets a site up on MySQL only: point %s at a MySQL database.',
                FunctionalDatabase::VARIABLE
            ));
        }

        foreach (self::INSTALLED as $file) {
            if (is_file(CONFIG_PATH . 'autoload/' . $file)) {
                self::markTestSkipped(sprintf(
                    'This checkout is a site already (config/autoload/%s), which the installer refuses and the '
                    . 'test must not overwrite. Run it in a fresh checkout, the way CI does.',
                    $file
                ));
            }
        }

        self::$existing = array_values(
            array_filter(self::WRITTEN, static fn (string $file): bool => is_file(CONFIG_PATH . 'autoload/' . $file))
        );

        $database->prepare();
        self::startServer();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }

        foreach (array_diff(self::WRITTEN, self::$existing) as $file) {
            if (is_file(CONFIG_PATH . 'autoload/' . $file)) {
                unlink(CONFIG_PATH . 'autoload/' . $file);
            }
        }
    }

    protected function setUp(): void
    {
        $this->http = HttpClient::create(['base_uri' => 'http://' . self::$address, 'max_redirects' => 0]);
    }

    public function testASiteIsInstalledFromScratchAndOpensForItsAdministrator(): void
    {
        $database = FunctionalDatabase::fromEnvironment()->config();

        self::assertSame(200, $this->get('/install/')->getStatusCode(), 'The first step did not open.');
        self::assertSame(200, $this->get('/install/?step=2')->getStatusCode(), 'The check of the server did not open.');
        $this->assertMissingFoldersAreCreated();

        // The database: a wrong password and a database that is not there are refused with a word
        // about the field; the right details build the schema and lead on.
        $form = [
            'db_host'     => $database['db_host'],
            'db_port'     => $database['db_port'],
            'db_name'     => $database['db_name'],
            'db_user'     => $database['db_user'],
            'db_password' => $database['db_pass'],
        ];

        self::assertStringContainsString(
            'Invalid database user or password',
            $this->content($this->post('/install/?step=3', ['db_password' => $database['db_pass'] . '-wrong'] + $form))
        );
        self::assertStringContainsString(
            'Database does not exist',
            $this->content($this->post('/install/?step=3', ['db_name' => 'johncms_missing_test'] + $form))
        );
        self::assertFileDoesNotExist(CONFIG_PATH . 'autoload/database.local.php', 'A refused database was written down.');

        $this->assertRedirectsTo('/install/?step=4', $this->post('/install/?step=3', $form));
        self::assertFileExists(CONFIG_PATH . 'autoload/database.local.php');

        // An attempt cut short after it created an account: the last form leads back to the
        // database, which is built anew, and nothing of that attempt is left.
        $connection = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $database['db_host'], $database['db_port'], $database['db_name']),
            (string) $database['db_user'],
            (string) $database['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $connection->exec("SET SESSION sql_mode = ''");
        $connection->exec("INSERT INTO users (name, name_lat) VALUES ('interrupted', 'interrupted')");
        $this->assertRedirectsTo('/install/?step=3', $this->get('/install/?step=4'));
        $this->assertRedirectsTo('/install/?step=4', $this->post('/install/?step=3', $form));
        self::assertSame(0, (int) $connection->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // The site and its administrator: a form left empty is refused, a filled one finishes the job.
        self::assertSame(
            200,
            $this->post('/install/?step=4', ['homeurl' => '', 'email' => '', 'admin_login' => '', 'admin_password' => ''])
                ->getStatusCode()
        );
        self::assertFileDoesNotExist(CONFIG_PATH . 'autoload/system.local.php', 'An empty form installed the site.');

        // The demo data goes in under its Chinese names: such a name leaves nothing for a latin
        // address, and the addresses of the sections have to be unique all the same.
        $this->assertRedirectsTo('/install/', $this->get('/install/?set_locale=zh-Hans'));
        $this->assertRedirectsTo('/install/?step=5', $this->post('/install/?step=4', [
            'homeurl'        => 'http://' . self::$address,
            'email'          => 'admin@example.com',
            'admin_login'    => 'admin',
            'admin_password' => self::PASSWORD,
            'install_demo'   => 1,
        ]));
        self::assertFileExists(CONFIG_PATH . 'autoload/system.local.php');
        self::assertSame(
            [['视频', 'video']],
            $connection->query('SELECT rus_name, slug FROM download__category WHERE id = 2')->fetchAll(PDO::FETCH_NUM)
        );
        self::assertFileExists(DATA_PATH . 'system-update.json');
        $completion = json_decode(json: (string) file_get_contents(DATA_PATH . 'system-update.json'), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(CMS_VERSION, $completion['cms']);
        self::assertFalse($completion['running']);
        self::assertSame(200, $this->get('/install/?step=5')->getStatusCode(), 'The last step did not open.');

        // Once the site exists, the installer is closed: anybody could build it again otherwise.
        self::assertStringContainsString('The system is already installed', $this->content($this->get('/install/')));

        // The site, opened by the administrator the installer signed in.
        self::assertSame(200, $this->get('/')->getStatusCode(), 'The home page of the new site did not open.');
        self::assertSame(200, $this->get('/mail')->getStatusCode(), 'The mail did not open.');
        self::assertSame(200, $this->get('/admin')->getStatusCode(), 'The panel did not let the new administrator in.');
        $this->assertModuleUpdatesUseFreshServices();
    }

    /**
     * Some hosting unpackers skip empty files, and the folders of uploads hold nothing else.
     */
    private function assertMissingFoldersAreCreated(): void
    {
        $library = UPLOAD_PATH . 'library';
        $aside = UPLOAD_PATH . 'library-installer-test';
        // The deepest first, the order they are removed in.
        $folders = ['/images/big', '/images/orig', '/images/small', '/images', '/tmp', ''];
        self::assertTrue(rename($library, $aside));

        try {
            $page = $this->content($this->get('/install/?step=2'));

            foreach ($folders as $folder) {
                self::assertDirectoryExists($library . $folder);
            }

            self::assertStringNotContainsString('public/upload/library', $page);
        } finally {
            foreach ($folders as $folder) {
                if (is_dir($library . $folder)) {
                    rmdir($library . $folder);
                }
            }

            rename($aside, $library);
        }
    }

    private function assertModuleUpdatesUseFreshServices(): void
    {
        $directory = ROOT_PATH . 'modules/test/updatefixture';
        mkdir($directory . '/src/Install', 0o777, true);
        mkdir($directory . '/config', 0o777, true);
        $manifest = [
            'key' => 'test/updatefixture', 'alias' => 'updatefixture', 'name' => 'Update fixture', 'version' => '1.0.0',
            'autoload' => ['psr-4' => ['UpdateFixture\\' => 'src/']],
            'requires' => ['modules' => ['johncms/collections' => '*']],
        ];
        file_put_contents($directory . '/module.php', '<?php return ' . var_export($manifest, true) . ';');
        file_put_contents($directory . '/config/services.php', <<<'PHP'
<?php
return static function (\Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator $container): void {
    $container->services()->set(\UpdateFixture\Sync::class)->autowire()->autoconfigure();
    $container->services()->set(\UpdateFixture\Collections::class)->autowire()->tag('johncms.collections.declaration_provider');
};
PHP);
        file_put_contents($directory . '/src/Sync.php', <<<'PHP'
<?php
namespace UpdateFixture;
final class Sync implements \Johncms\Updates\DeclarationSynchronizerInterface
{
    public function owner(): string { return 'test/updatefixture'; }
    public function synchronize(): void { file_put_contents(DATA_PATH . 'fixture-update.log', "sync\n"); }
    public function validate(): void { file_put_contents(DATA_PATH . 'fixture-update.log', "validate\n", FILE_APPEND); }
}
PHP);
        file_put_contents($directory . '/src/Collections.php', <<<'PHP'
<?php
namespace UpdateFixture;
final class Collections implements \Johncms\Modules\Collections\Application\Extension\CollectionDeclarationProviderInterface
{
    public function owner(): string { return 'test/updatefixture'; }
    public function collections(): iterable
    {
        $v2 = is_file(DATA_PATH . 'fixture-declaration-v2');
        $fields = [new \Johncms\Modules\Collections\Application\DTO\CollectionFieldDeclarationDTO(
            'title', new \Johncms\Modules\Collections\Application\DTO\CollectionLabelDTO('collections', 'Fixture title'),
            $v2 ? \Johncms\Modules\Collections\Domain\Enums\FieldType::Integer : \Johncms\Modules\Collections\Domain\Enums\FieldType::String_
        )];
        if ($v2) {
            $fields[] = new \Johncms\Modules\Collections\Application\DTO\CollectionFieldDeclarationDTO(
                'extra', new \Johncms\Modules\Collections\Application\DTO\CollectionLabelDTO('collections', 'Fixture extra'),
                \Johncms\Modules\Collections\Domain\Enums\FieldType::String_
            );
        }
        yield new \Johncms\Modules\Collections\Application\DTO\CollectionDeclarationDTO('articles', 'fixture_articles',
            new \Johncms\Modules\Collections\Application\DTO\CollectionLabelDTO('collections', 'Fixture articles'), 'collections.manage', $fields);
    }
}
PHP);
        file_put_contents($directory . '/src/Install/Installer.php', <<<'PHP'
<?php
namespace UpdateFixture\Install;
final class Installer extends \Johncms\Modules\Installer
{
    public function update(string $from, string $to): void
    {
        di(\Johncms\Updates\SystemOperationContext::class)->requireActive();
        if (file_get_contents(DATA_PATH . 'fixture-update.log') !== "sync\n") {
            throw new \RuntimeException('Declarations were not synchronized before the hook.');
        }
        $api = di(\Johncms\Modules\Collections\Application\Api\CollectionsApiInterface::class);
        if ($api->findDeclaredCollection('johncms/news', 'articles') === null) { throw new \RuntimeException('The news declaration was not synchronized.'); }
        $schema = di(\Johncms\Modules\Collections\Application\Api\CollectionSchemaApiInterface::class);
        $collection = $api->findDeclaredCollection('test/updatefixture', 'articles');
        if ($collection === null) { throw new \RuntimeException('The owned collection was not synchronized before the hook.'); }
        $identityFile = DATA_PATH . 'fixture-owned-id';
        if (is_file($identityFile) && (int) file_get_contents($identityFile) !== $collection->id) { throw new \RuntimeException('Collection identity changed.'); }
        file_put_contents($identityFile, (string) $collection->id);
        $entry = $api->getItemByCode($collection->id, null, 'entry');
        if ($entry === null) {
            $id = $api->addItem(new \Johncms\Modules\Collections\Application\DTO\CollectionItemFormDTO($collection->id, null, 'entry', 'Entry', true, null, null, 100, null, null, ['title' => '12']));
            $entry = $api->getItem($id);
        }
        if (is_file(DATA_PATH . 'fixture-declaration-v2')) {
            $fields = $schema->getFields($collection->id);
            if (count($fields) !== 2) { throw new \RuntimeException('New field was not added on enable/update.'); }
            $title = array_values(array_filter($fields, static fn ($field) => $field->code === 'title'))[0];
            if ($title->type !== \Johncms\Modules\Collections\Domain\Enums\FieldType::Integer) {
                di(\Johncms\Database\ConnectionInterface::class)->transaction(function () use ($schema, $api, $entry, $title, $collection): void {
                    $schema->saveField($title->id, new \Johncms\Modules\Collections\Application\DTO\CollectionFieldFormDTO($collection->id, 'title', $title->messageId, \Johncms\Modules\Collections\Domain\Enums\FieldType::Integer, false, false, 100));
                    $api->patchItem($entry->id, new \Johncms\Modules\Collections\Application\DTO\CollectionItemPatchDTO(values: ['title' => (string) $entry->values['title']]));
                });
            }
            if ($api->getItem($entry->id)->values['title'] !== 12) { throw new \RuntimeException('Hook conversion did not preserve the item value.'); }
        }
        file_put_contents(DATA_PATH . 'fixture-update.log', "hook\n", FILE_APPEND);
    }
}
PHP);
        try {
            foreach (['module:install', 'module:disable', 'module:enable', 'module:update'] as $command) {
                $lines = [];
                exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(ROOT_PATH . 'system/bin/console')
                    . ' ' . escapeshellarg($command) . ' test/updatefixture 2>&1', $lines, $code);
                self::assertSame(0, $code, implode(PHP_EOL, $lines));
                if ($command !== 'module:disable') {
                    self::assertSame("sync\nhook\nvalidate\n", file_get_contents(DATA_PATH . 'fixture-update.log'));
                    unlink(DATA_PATH . 'fixture-update.log');
                    if ($command === 'module:install') { file_put_contents(DATA_PATH . 'fixture-declaration-v2', '1'); }
                }
            }
        } finally {
            exec('rm -rf ' . escapeshellarg($directory));
            foreach (['fixture-declaration-v2', 'fixture-owned-id'] as $file) { if (is_file(DATA_PATH . $file)) { unlink(DATA_PATH . $file); } }
        }
    }

    private function get(string $uri): ResponseInterface
    {
        return $this->send('GET', $uri, []);
    }

    /**
     * @param array<string, string|int> $form
     */
    private function post(string $uri, array $form): ResponseInterface
    {
        return $this->send('POST', $uri, ['body' => $form]);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function send(string $method, string $uri, array $options): ResponseInterface
    {
        $cookies = array_map(
            static fn (string $name, string $value): string => $name . '=' . $value,
            array_keys($this->cookies),
            $this->cookies
        );

        $response = $this->http->request($method, $uri, $options + [
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (InstallerTest)',
                'Cookie'     => implode('; ', $cookies),
            ],
        ]);

        foreach ($response->getHeaders(false)['set-cookie'] ?? [] as $header) {
            [$name, $value] = explode('=', explode(';', $header, 2)[0], 2) + [1 => ''];
            $this->cookies[trim($name)] = $value;
        }

        return $response;
    }

    private function content(ResponseInterface $response): string
    {
        return $response->getContent(false);
    }

    private function assertRedirectsTo(string $location, ResponseInterface $response): void
    {
        self::assertSame(
            302,
            $response->getStatusCode(),
            sprintf('Expected a redirect to %s. The server log is in %s.', $location, self::$log)
        );
        self::assertSame($location, $response->getHeaders(false)['location'][0] ?? null);
    }

    private static function startServer(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('No free port for the built-in server.');
        }

        self::$address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        self::$log = sys_get_temp_dir() . '/johncms-installer-test.log';
        $server = proc_open(
            [
                PHP_BINARY,
                '-d',
                'disable_functions=' . implode(',', self::DISABLED_FUNCTIONS),
                '-d',
                'open_basedir=' . ROOT_PATH . PATH_SEPARATOR . sys_get_temp_dir(),
                '-S',
                self::$address,
                '-t',
                ROOT_PATH . 'public',
                __DIR__ . '/router.php',
            ],
            [0 => ['pipe', 'r'], 1 => ['file', self::$log, 'w'], 2 => ['file', self::$log, 'w']],
            $pipes,
            ROOT_PATH
        );

        if ($server === false) {
            throw new RuntimeException('The built-in server of PHP did not start.');
        }

        self::$server = $server;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $connection = @fsockopen('127.0.0.1', (int) substr((string) strrchr(self::$address, ':'), 1));

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(100_000);
        }

        throw new RuntimeException(sprintf('The built-in server did not answer at %s. Its log: %s', self::$address, self::$log));
    }
}
