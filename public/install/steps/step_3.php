<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Checker\DBChecker;
use Johncms\Config\ConfigRepository;
use Johncms\Database\Migrations\Migrator;
use Johncms\Database\Schema\SchemaInterface;
use Johncms\Http\Request;
use Twig\Markup;

/** @var Request $request Built by the installer entry point, which includes this file. */

$viewData += ['title' => __('Database'), 'page_title' => __('Database')];

$defaultHost = 'localhost';
$defaultUser = '';
$defaultPassword = '';
$defaultDatabase = 'johncms';

// Silenced: the root of the server is outside of open_basedir on a shared hosting.
if (@file_exists('/.dockerenv')) {
    $envFile = ROOT_PATH . '.env';
    if (file_exists($envFile)) {
        $env = [];
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if (str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $env[trim($key)] = trim($value, " \t\"'");
        }
        $projectName     = $env['COMPOSE_PROJECT_NAME'] ?? '';
        $defaultHost     = $projectName !== '' ? $projectName . '.mariadb' : $defaultHost;
        $defaultUser     = $env['DB_USERNAME'] ?? $defaultUser;
        $defaultPassword = $env['DB_PASSWORD'] ?? $defaultPassword;
        $defaultDatabase = $env['DB_DATABASE'] ?? $defaultDatabase;
    }
}

$fields = [
    'db_host'     => $request->body('db_host', $defaultHost),
    'db_port'     => $request->bodyInt('db_port', 3306),
    'db_name'     => $request->body('db_name', $defaultDatabase),
    'db_user'     => $request->body('db_user', $defaultUser),
    'db_password' => $request->body('db_password', $defaultPassword),
];

$errors = [];

if ($request->getMethod() === 'POST') {
    $capsule = new Capsule();
    $capsule->addConnection(
        [
            'driver'    => 'mysql',
            'host'      => $fields['db_host'],
            'port'      => $fields['db_port'],
            'database'  => $fields['db_name'],
            'username'  => $fields['db_user'],
            'password'  => $fields['db_password'],
            'charset'   => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix'    => '',
            'timezone'  => '+00:00',
            'engine'    => 'InnoDB ROW_FORMAT=DYNAMIC',
        ]
    );
    $capsule->setAsGlobal();
    $connection = $capsule->getConnection();

    try {
        $connection->getPdo();
        $db_checker = new DBChecker();
        $version_info = $db_checker->versionInfo();
        $check_mysqlnd = $db_checker->checkMysqlnd();

        $db_settings = [
            'pdo' => [
                'db_host' => $fields['db_host'],
                'db_port' => $fields['db_port'],
                'db_name' => $fields['db_name'],
                'db_user' => $fields['db_user'],
                'db_pass' => $fields['db_password'],
            ],
        ];
        $db_file = "<?php\n\n" . 'return ' . var_export($db_settings, true) . ";\n";

        if (
            $check_mysqlnd &&
            (! $version_info['error'] || $request->body('anyway_continue') === 'yes') &&
            is_writable(CONFIG_PATH . 'autoload')
        ) {
            // The file with the connection details opens the site to visitors, so it is written
            // last: an installation cut short in the middle, by the time limit of the hosting for
            // one, leaves no such file, and the next attempt starts over. One may be left by an
            // earlier attempt.
            $db_config = CONFIG_PATH . 'autoload/database.local.php';
            if (is_file($db_config)) {
                unlink($db_config);
            }

            // The migrator asks the container for the database, which reads the configuration.
            ConfigRepository::init(array_replace(ConfigRepository::all(), $db_settings));

            // On MySQL below 5.7 a 255-character utf8mb4 column cannot be indexed.
            if ($version_info['error']) {
                di(SchemaInterface::class)->setDefaultStringLength(191);
            }

            // Recreate the selected database from scratch, matching the legacy installer.
            Capsule::schema()->dropAllTables();

            // The schema of the core and of every module, from the same migrations an existing
            // site is brought up to date with: there is no second description to drift from.
            di(Migrator::class)->run();

            if (file_put_contents($db_config, $db_file) !== false) {
                header('Location: /install/?step=4');
                exit;
            }

            $errors['unknown'][] = __("ERROR: Can't write database.local.php");
        }

        if ($version_info['error']) {
            $db_version_error = true;
            // These messages carry markup of their own, so they reach the alert as Markup; the
            // values reported by the server are escaped before they are put into it.
            $errors['unknown'][] = new Markup(__("Correct work of JohnCMS is not guaranteed on your version of mysql server.<br>You can ignore this warning at your own risk."), 'UTF-8');
            $errors['unknown'][] = new Markup(
                __(
                    "Server name: <b>%s</b>. <br>Your mysql server version is <b>%s</b>. But <b>%s</b> is required.",
                    htmlspecialchars($version_info['server_name']),
                    htmlspecialchars($version_info['version_clean']),
                    htmlspecialchars($version_info['required_version'])
                ),
                'UTF-8'
            );
        }

        if (! $check_mysqlnd) {
            $errors['unknown'][] = new Markup(__("The system requires a properly configured <a href='https://www.php.net/manual/en/intro.mysqlnd.php' target='_blank'>MySQL Native Driver (mysqlnd)</a>."), 'UTF-8');
            $errors['unknown'][] = __("Please contact your hosting provider's technical support to resolve this issue.");
        }

        if (empty($errors['unknown'])) {
            $errors['unknown'][] = __("ERROR: Can't write database.local.php");
        }
    } catch (Exception $exception) {
        $db_error = $exception->getMessage();
        $error_code = $exception->getCode();
        if ($error_code === 2002) {
            $errors['db_host'][] = __('Invalid database host name');
        } elseif ($error_code === 1045) {
            $errors['db_user'][] = __('Invalid database user or password');
        } elseif ($error_code === 1049) {
            $errors['db_name'][] = __('Database does not exist');
        } else {
            $errors['unknown'][] = $db_error;
            if (file_exists(CONFIG_PATH . 'autoload/database.local.php')) {
                unlink(CONFIG_PATH . 'autoload/database.local.php');
            }
        }
    }
}

$data = [
    'errors'             => $errors,
    'fields'             => $fields,
    'next_step_disabled' => false,
    'db_version_error'   => $db_version_error ?? false,
];

echo $view->render('@install/step-3.twig', $viewData + ['data' => $data]);
