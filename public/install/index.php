<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

use Gettext\TranslatorFunctions;
use Johncms\Http\Request;
use Johncms\Http\RequestFactory;
use Johncms\System\i18n\TextDirection;
use Johncms\System\i18n\Translator;
use Johncms\View\Twig\TwigRenderer;
use Symfony\Component\HttpFoundation\RequestStack;

// Check the current PHP version
if (PHP_VERSION_ID < 80401) {
    die('<div style="text-align: center; font-size: xx-large"><strong>ERROR!</strong><br>Your needs PHP 8.4.1 or higher</div>');
}

// Resolved from __DIR__: this line runs before the constants are defined.
require dirname(__DIR__, 2) . '/vendor/autoload.php';

// Load the configuration
$config = (new \Johncms\Config\ConfigLoader(CONFIG_PATH . 'autoload'))->load();
\Johncms\Config\ConfigRepository::init($config);

// The installer is reachable by anyone before the site exists, so it needs the same error
// handling as the front controller: failures are logged, and their details are shown only
// when DEBUG allows it. Without this an uncaught exception here is governed by php.ini
// display_errors and can dump a stack trace to the visitor.
ini_set('display_errors', DEBUG ? 'On' : 'Off');
ini_set('log_errors', 'On');
ini_set('error_log', \Johncms\Logs\LoggerFactory::currentFile());

// The migrations and the demo data run inside one request each, which on a slow database takes
// longer than the usual 30 seconds. The limit is only ever raised (0 means there is none), and a
// hosting that forbids changing it leaves the installer with its own.
$timeLimit = (int) ini_get('max_execution_time');
if ($timeLimit > 0 && $timeLimit < 300) {
    ini_set('max_execution_time', '300');
}

$container = \Johncms\Container\PSRContainerFactory::getContainer();
(new \Johncms\Logs\GlobalErrorHandler(
    logger:    $container->get(\Psr\Log\LoggerInterface::class),
    container: $container
))->registerHandlers();

session_name('SESID');
session_start();

// The installer runs before the application exists, so it builds its own request instead of
// asking the container for one. The steps below are included into this scope and use it.
/** @var Request $request */
$request = $container->get(RequestFactory::class)($container);

// Services that outlive a single request read the current one off the stack. The bootstrap does
// this for the site; the installer never runs it, so without this line anything asking for the
// request being served — Environment, which step 4 takes the administrator's IP from — throws.
$container->get(RequestStack::class)->push($request);

$translator = new Translator();
$translator->setLocale($_SESSION['lng'] ?? 'en');
$translator->addTranslationDomain('system', ROOT_PATH . 'system/locale', false);
$translator->addTranslationDomain('install', __DIR__ . '/locale');
$translator->defaultDomain('install');
TranslatorFunctions::register($translator);

// The installer has an environment of its own: there is no site yet, so nothing of a visitor,
// a csrf token or the installed modules is available to its templates.
$view = new TwigRenderer($container->get('johncms.twig.install'));

// Shared by every step; a step adds its own title and data to this.
$viewData = [
    'locale' => $translator->getLocale(),
    'is_rtl' => TextDirection::isRightToLeft($translator->getLocale()),
];

$current_step = $request->queryInt('step', 1);

$installed = is_file(CONFIG_PATH . 'autoload/database.local.php') && is_file(CONFIG_PATH . 'autoload/system.local.php');

// Only the session that has just finished the installation is shown its last step.
$justInstalled = $current_step === 5 && ($_SESSION['install_completed'] ?? false) === true;

if ($installed && ! $justInstalled) {
    die('<div style="text-align: center; font-size: xx-large"><strong>ERROR!</strong><br>The system is already installed</div>');
}

if (! $installed && $current_step === 5) {
    header('Location: /install/');
    exit;
}

$steps = [
    [
        'name'    => __('Preparing for installation'),
        'active'  => ($current_step > 1),
        'current' => ($current_step === 1),
    ],
    [
        'name'    => __('Checking parameters'),
        'active'  => ($current_step > 2),
        'current' => ($current_step === 2),
    ],
    [
        'name'    => __('Database'),
        'active'  => ($current_step > 3),
        'current' => ($current_step === 3),
    ],
    [
        'name'    => __('Setting'),
        'active'  => ($current_step > 4),
        'current' => ($current_step === 4),
    ],
    [
        'name'    => __('Completion'),
        'active'  => ($current_step > 5),
        'current' => ($current_step === 5),
    ],
];

$viewData += ['current_step' => $current_step, 'steps' => $steps, 'cms_version' => CMS_VERSION];

switch ($current_step) {
    case 5:
        require __DIR__ . '/steps/step_5.php';
        break;

    case 4:
        require __DIR__ . '/steps/step_4.php';
        break;

    case 3:
        require __DIR__ . '/steps/step_3.php';
        break;

    case 2:
        require __DIR__ . '/steps/step_2.php';
        break;

    default:
        require __DIR__ . '/steps/step_1.php';
}
