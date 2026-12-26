<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

/*
 * Updates a site in the browser, for a hosting without a console: the same system:update runs
 * here. Nobody can sign in as an administrator before the update, so the owner confirms the site
 * is theirs by creating a file in data/ (UpdateAccessKey). Until then the page tells a visitor
 * nothing about the site but the version.
 */

use Gettext\TranslatorFunctions;
use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\Authorization\LegacyAccessMigration;
use Johncms\Http\RequestFactory;
use Johncms\System\i18n\TextDirection;
use Johncms\System\i18n\Translator;
use Johncms\Updates\LegacyUploads;
use Johncms\Updates\SystemUpdater;
use Johncms\Updates\SystemUpdateStateInterface;
use Johncms\Updates\UpdateAccessKey;
use Johncms\View\Twig\TwigRenderer;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\RequestStack;

// Check the current PHP version
if (PHP_VERSION_ID < 80401) {
    die('<div style="text-align: center; font-size: xx-large"><strong>ERROR!</strong><br>Your needs PHP 8.4.1 or higher</div>');
}

/** @var \Composer\Autoload\ClassLoader $composerLoader */
$composerLoader = require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (! is_file(CONFIG_PATH . 'autoload/database.local.php') || ! is_file(CONFIG_PATH . 'autoload/system.local.php')) {
    header('Location: /install/');
    exit;
}

$config = (new \Johncms\Config\ConfigLoader(CONFIG_PATH . 'autoload'))->load();
\Johncms\Config\ConfigRepository::init($config);

// The page is open to anyone, so the details of a failure go to the log only.
ini_set('display_errors', DEBUG ? 'On' : 'Off');
ini_set('log_errors', 'On');
ini_set('error_log', \Johncms\Logs\LoggerFactory::currentFile());

// The compiled container of 9.9 has the same name and knows none of the classes of this version.
if (! is_file(DATA_PATH . 'system-update.json') && is_file(CACHE_PATH . 'container.php')) {
    unlink(CACHE_PATH . 'container.php');
}

(new \Johncms\Modules\ModuleAutoloader($composerLoader, \Johncms\Modules\ModuleRegistryFactory::registry()))->register();

$container = \Johncms\Container\PSRContainerFactory::getContainer();
$logger = $container->get(LoggerInterface::class);
(new \Johncms\Logs\GlobalErrorHandler(logger: $logger, container: $container))->registerHandlers();

// A session of its own: the one of the site belongs to the application, which is not running.
session_name('JCUPDATE');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict']);

$request = $container->get(RequestFactory::class)($container);
$container->get(RequestStack::class)->push($request);

// The language of the site: its owner is the only reader.
$locale = (string) config('johncms.lng', 'en');
$translator = new Translator();
$translator->setLocale(is_file(__DIR__ . '/locale/' . basename($locale) . '.lng.php') ? basename($locale) : 'en');
$translator->addTranslationDomain('system', ROOT_PATH . 'system/locale', false);
$translator->addTranslationDomain('install', __DIR__ . '/locale');
$translator->defaultDomain('install');
TranslatorFunctions::register($translator);

$accessKey = $container->get(UpdateAccessKey::class);
$keyName = is_string($_SESSION['update_key'] ?? null) ? $_SESSION['update_key'] : '';

if (! $accessKey->isValid($keyName)) {
    $keyName = $accessKey->generate();
    $_SESSION['update_key'] = $keyName;
}

// The update takes minutes, and the session file would stay locked for a page opened meanwhile.
session_write_close();

$confirmed = $accessKey->isConfirmed($keyName);
$data = [
    'state'         => 'key',
    'key_file'      => 'data/' . $keyName,
    'key_name'      => $keyName,
    'not_confirmed' => $request->queryParam('check') !== '' && ! $confirmed,
    'not_writable'  => [],
    'not_moved'     => [],
    'error'         => '',
    'output'        => '',
];

if ($confirmed) {
    $data['state'] = 'ready';

    try {
        // Boots Eloquent; the models have no connection otherwise.
        $container->get(Capsule::class)->getConnection()->getPdo();
        $state = $container->get(SystemUpdateStateInterface::class);

        foreach (['data' => DATA_PATH, 'data/cache' => CACHE_PATH, 'public' => PUBLIC_PATH, 'public/upload' => UPLOAD_PATH] as $name => $path) {
            if (! is_writable($path)) {
                $data['not_writable'][] = $name;
            }
        }

        if (! $state->hasStarted()) {
            $data['not_moved'] = $container->get(LegacyUploads::class)->notMoved();
        }

        if ($data['not_writable'] !== [] || $data['not_moved'] !== []) {
            $data['state'] = 'blocked';
        } elseif (! $state->isRequired() && ! $container->get(LegacyAccessMigration::class)->isPending()) {
            $data['state'] = 'done';
        } elseif ($request->isPost() && hash_equals($keyName, $request->body('key'))) {
            // The work goes on when the browser gives up waiting. A hosting that forbids changing
            // the limit stops it anyway, and the next run continues.
            ini_set('max_execution_time', '0');
            ignore_user_abort(true);

            $output = new BufferedOutput();

            try {
                $container->get(SystemUpdater::class)->run(new ArrayInput([]), $output);
                $data['state'] = 'done';
            } finally {
                $data['output'] = trim($output->fetch());
            }
        }
    } catch (Throwable $exception) {
        $logger->error('The update in the browser failed.', ['exception' => $exception]);
        $data['state'] = 'failed';
        $data['error'] = $exception->getMessage();
    }

    if ($data['state'] === 'done') {
        $accessKey->forget($keyName);
    }
}

header('Cache-Control: no-store');

echo (new TwigRenderer($container->get('johncms.twig.install')))->render('@install/update.twig', [
    'locale'      => $translator->getLocale(),
    'is_rtl'      => TextDirection::isRightToLeft($translator->getLocale()),
    'steps'       => [],
    'cms_version' => CMS_VERSION,
    'title'       => __('Site update'),
    'page_title'  => __('Update to JohnCMS %s', CMS_VERSION),
    'data'        => $data,
]);
