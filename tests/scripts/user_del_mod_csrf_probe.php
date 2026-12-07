<?php

declare(strict_types=1);

/**
 * UserController::del() / mod() 裸 GET 写操作拦截探测
 *
 * 用法: php tests/scripts/user_del_mod_csrf_probe.php <mode>
 *
 * mode:
 *   del_get           裸 GET del → 拒绝，不得调用 delUser()
 *   del_post          POST del   → 允许，调用 delUser()
 *   status_get        裸 GET mod field=status → 拒绝，不得调用 modUser()
 *   status_post       POST mod field=status → 允许，调用 modUser()
 */

ini_set('display_errors', '0');
$errorLevel = E_ALL & ~E_DEPRECATED;
if (defined('E_STRICT') && PHP_VERSION_ID < 80400) {
    $errorLevel = $errorLevel & ~E_STRICT;
}
error_reporting($errorLevel);

$mode = isset($argv[1]) ? (string) $argv[1] : '';
if ($mode === '') {
    fwrite(STDERR, "missing mode\n");
    exit(2);
}

$sourcePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR;
$sourcePath = realpath($sourcePath) . DIRECTORY_SEPARATOR;
define('ROOT_PATH', $sourcePath);
define('APP_PATH', $sourcePath . 'apps');
define('CORE_PATH', $sourcePath . 'core');
define('CONF_PATH', $sourcePath . 'config');
define('RUN_PATH', $sourcePath . 'runtime');
defined('SITE_DIR') || define('SITE_DIR', '');
defined('CORE_DIR') || define('CORE_DIR', '/core');
defined('APP_VERSION') || define('APP_VERSION', 'test');
defined('RELEASE_TIME') || define('RELEASE_TIME', '0');

require CORE_PATH . '/function/handle.php';
require CORE_PATH . '/basic/Config.php';
require CORE_PATH . '/basic/Response.php';
eval('namespace core\\basic; class Url { public static function get($path, $suffix = null) { $path = trim((string) $path, "/"); if (strpos($path, "admin/") === 0) { $path = substr($path, 6); } return "/admin.php?p=/" . $path; } }');

require CORE_PATH . '/function/helper.php';
defined('M') || define('M', 'admin');
defined('C') || define('C', 'User');
defined('URL') || define('URL', '/admin.php?p=/User/index');
require APP_PATH . '/common/function.php';
require CORE_PATH . '/basic/Controller.php';
require APP_PATH . '/admin/controller/system/UserController.php';

$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

class UserCsrfProbeModelDouble
{
    public function delUser($ucode)
    {
        echo 'DEL_CALLED:' . $ucode . "\n";
        return true;
    }

    public function modUser($ucode, $data)
    {
        echo 'MOD_CALLED:' . $ucode . ':' . $data . "\n";
        return true;
    }

    public function getUser($ucode)
    {
        $row = new stdClass();
        $row->ucode = $ucode;
        return $row;
    }
}

function user_csrf_probe_make_controller()
{
    $refClass = new ReflectionClass(\app\admin\controller\system\UserController::class);
    $controller = $refClass->newInstanceWithoutConstructor();
    $modelProperty = $refClass->getProperty('model');
    if (PHP_VERSION_ID < 80100) {
        $modelProperty->setAccessible(true);
    }
    $modelProperty->setValue($controller, new UserCsrfProbeModelDouble());
    return $controller;
}

$_GET['ucode'] = '10002';

$_SERVER['REQUEST_METHOD'] = substr($mode, -5) === '_post' ? 'POST' : 'GET';

switch ($mode) {
    case 'del_get':
        // 无 $_POST
        user_csrf_probe_make_controller()->del();
        break;
    case 'del_post':
        $_POST['formcheck'] = 'probe-token';
        user_csrf_probe_make_controller()->del();
        break;
    case 'status_get':
        $_GET['field'] = 'status';
        $_GET['value'] = '0';
        user_csrf_probe_make_controller()->mod();
        break;
    case 'status_post':
        $_POST['field'] = 'status';
        $_POST['value'] = '0';
        user_csrf_probe_make_controller()->mod();
        break;
    default:
        fwrite(STDERR, "unknown mode: $mode\n");
        exit(2);
}
