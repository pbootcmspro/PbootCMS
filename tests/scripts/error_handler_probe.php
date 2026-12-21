<?php

declare(strict_types=1);

/**
 * Basic 错误入口独立进程探测
 *
 * 用法: php tests/scripts/error_handler_probe.php <mode> <doc_path> <debug 0|1> <ajax 0|1>
 *
 * mode:
 *   exception, undef_func, require_missing, memory, redeclare, signature,
 *   class_missing, debug_deprecated, debug_escape, unwritable, deep_trace, user_error,
 *   repeat_a, repeat_b（同一行抛出不同消息）, no_log_class（日志类无法载入）,
 *   compile_deprecated（首个错误发生在编译阶段）, timeout_locked（持有日志文件锁时超时）,
 *   deep_warning（深层递归中的非致命错误）
 */

date_default_timezone_set('Asia/Shanghai');

$mode = isset($argv[1]) ? (string) $argv[1] : '';
$doc = isset($argv[2]) ? str_replace('\\', '/', (string) $argv[2]) : '';
$debug = isset($argv[3]) && (string) $argv[3] === '1';
$ajax = isset($argv[4]) && (string) $argv[4] === '1';
if ($mode === '' || $doc === '') {
    fwrite(STDERR, "missing args\n");
    exit(2);
}

if ($debug) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL ^ E_WARNING ^ E_NOTICE);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ERROR);
}
ini_set('log_errors', '1');
ini_set('error_log', $doc . '/php_error.log');
set_include_path($doc . '/include_sentinel');

$sourcePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR;
$sourcePath = realpath($sourcePath);
if ($sourcePath === false) {
    fwrite(STDERR, "source path missing\n");
    exit(2);
}
$sourcePath = str_replace('\\', '/', $sourcePath);

define('ROOT_PATH', $sourcePath);
define('APP_PATH', $sourcePath . '/apps');
define('CORE_PATH', $sourcePath . '/core');
define('CONF_PATH', $doc . '/config');
define('RUN_PATH', $doc . '/runtime');
define('DOC_PATH', $doc);
defined('SITE_DIR') || define('SITE_DIR', '');
defined('CORE_DIR') || define('CORE_DIR', '/core');
defined('DATA_DIR') || define('DATA_DIR', '/data');
defined('APP_VERSION') || define('APP_VERSION', 'test');
defined('RELEASE_TIME') || define('RELEASE_TIME', '0');

$_SERVER['SERVER_SOFTWARE'] = 'probe';
if ($ajax) {
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
}

require CORE_PATH . '/function/handle.php';
require CORE_PATH . '/function/file.php';
require CORE_PATH . '/function/helper.php';
require CORE_PATH . '/basic/Config.php';
require CORE_PATH . '/basic/Response.php';
require CORE_PATH . '/basic/Basic.php';

$ref = new ReflectionClass('core\\basic\\Config');
$prop = $ref->getProperty('configs');
if (PHP_VERSION_ID < 80100) {
    $prop->setAccessible(true);
}
$prop->setValue(null, array(
    'debug' => $debug ? 1 : 0,
    'log_record_type' => 'db',
    'return_data_type' => 'html'
));

spl_autoload_register('core\\basic\\Basic::autoLoad', true, true);
set_error_handler('core\\basic\\Basic::errorHandler');
set_exception_handler('core\\basic\\Basic::exceptionHandler');

register_shutdown_function(static function () {
    $code = http_response_code();
    echo "\nHTTP_STATUS=" . ($code === false ? '0' : $code) . "\n";
});
register_shutdown_function('core\\basic\\Basic::shutdownFunction');

switch ($mode) {
    case 'exception':
        probe_outer('SECRET_ARG_xyz');
        break;
    case 'undef_func':
        probe_undef('SECRET_ARG_xyz');
        break;
    case 'require_missing':
        require $doc . '/missing_require.php';
        break;
    case 'memory':
        probe_memory();
        break;
    case 'redeclare':
        file_put_contents($doc . '/redeclare.php', "<?php\nfunction probe_dup() {}\nfunction probe_dup() {}\n");
        include $doc . '/redeclare.php';
        break;
    case 'signature':
        if (PHP_VERSION_ID < 80000) {
            echo "SKIP_SIGNATURE\n";
            exit(0);
        }
        file_put_contents(
            $doc . '/signature.php',
            "<?php\nclass ProbeParent403 { public function run(int \$items) {} }\n"
            . "class ProbeChild403 extends ProbeParent403 { public function run(string \$items) {} }\n"
        );
        include $doc . '/signature.php';
        break;
    case 'class_missing':
        echo class_exists('NoSuchProbeClass_xyz', true) ? "CLASS_EXISTS=1\n" : "CLASS_EXISTS=0\n";
        echo class_exists('OSS\\NoSuchProbe', true) ? "OSS=1\n" : "OSS=0\n";
        echo "CONTINUED\n";
        break;
    case 'debug_deprecated':
        probe_soft_errors();
        if (PHP_VERSION_ID >= 80400) {
            file_put_contents(
                $doc . '/deprecated.php',
                "<?php\nfunction probe_implicit_nullable(int \$a = null)\n{\n    return \$a;\n}\n"
            );
            include $doc . '/deprecated.php';
            probe_implicit_nullable(1);
        }
        echo json_encode(array('code' => 1, 'data' => 'ok'));
        break;
    case 'debug_escape':
        throw new Exception('<script>alert(1)</script>');
        break;
    case 'deep_trace':
        probe_deep(1000);
        break;
    case 'no_log_class':
        spl_autoload_register(static function ($class) {
            if ($class === 'core\\log\\LogError') {
                throw new Error('log class missing');
            }
        }, true, true);
        throw new Exception("probe no log class\n[PbootCMS][error] forged");
        break;
    case 'compile_deprecated':
        file_put_contents($doc . '/deprecated.php', "<?php\nfunction probe_compile_deprecated(int \$a = null) {}\necho 'COMPILED';\n");
        include $doc . '/deprecated.php';
        break;
    case 'timeout_locked':
        // 在日志类的命名空间里替换 flock：首次拿到锁后超时，之后改为不等待，回归时报告而不是挂起
        file_put_contents(
            $doc . '/flock.php',
            "<?php\nnamespace core\\log;\nfunction flock(\$fp, \$operation)\n{\n    static \$calls = 0;\n"
            . "    if (! \\flock(\$fp, \$operation | LOCK_NB)) {\n        echo 'LOCK_BLOCKED';\n        return false;\n    }\n"
            . "    if (\$calls ++ === 0) {\n        echo 'LOCK_HELD';\n        set_time_limit(1);\n        while (true) {\n        }\n    }\n    return true;\n}\n"
        );
        include $doc . '/flock.php';
        trigger_error('probe locked warning', E_USER_WARNING);
        echo "CONTINUED\n";
        break;
    case 'deep_warning':
        probe_deep_warning(20000);
        break;
    case 'repeat_a':
    case 'repeat_b':
        throw new Exception("probe\n" . $mode);
        break;
    case 'user_error':
        trigger_error('probe masked warning', E_USER_WARNING);
        trigger_error('probe user error', E_USER_ERROR);
        echo "CONTINUED\n";
        break;
    case 'unwritable':
        $blockDir = $doc . '/data/log';
        if (! is_dir($blockDir)) {
            mkdir($blockDir, 0777, true);
        }
        file_put_contents($blockDir . '/error', 'x');
        probe_outer('SECRET_ARG_xyz');
        break;
    default:
        fwrite(STDERR, "unknown mode: $mode\n");
        exit(2);
}

function probe_inner($secret)
{
    throw new Exception("boom\nline\ttab");
}

function probe_outer($secret)
{
    probe_inner($secret);
}

function probe_deep($depth)
{
    if ($depth === 0) {
        throw new Exception('probe deep trace');
    }
    probe_deep($depth - 1);
}

function probe_deep_warning($depth)
{
    if ($depth > 0) {
        probe_deep_warning($depth - 1);
        return;
    }
    $before = memory_get_peak_usage();
    trigger_error('probe deep warning', E_USER_WARNING);
    echo 'TRACE_BYTES=' . (memory_get_peak_usage() - $before) . "\n";
}

function probe_undef($secret)
{
    not_a_real_function_probe();
}

function probe_soft_errors()
{
    for ($i = 0; $i < 2; $i++) {
        trigger_error('probe user deprecated', E_USER_DEPRECATED);
        trigger_error('probe user warning', E_USER_WARNING);
        trigger_error('probe user notice', E_USER_NOTICE);
    }
}

function probe_memory()
{
    $limit = 32 * 1024 * 1024;
    $used = memory_get_usage(true);
    if ($used + 8 * 1024 * 1024 > $limit) {
        $limit = $used + 16 * 1024 * 1024;
    }
    if (ini_set('memory_limit', (string) $limit) === false) {
        fwrite(STDERR, "memory_limit ini_set failed\n");
        exit(2);
    }
    $chunks = array();
    $allocated = 0;
    $ceiling = 64 * 1024 * 1024;
    while ($allocated < $ceiling) {
        $chunks[] = str_repeat('x', 1024 * 512);
        $allocated += 1024 * 512;
    }
    fwrite(STDERR, "memory limit was not exhausted\n");
    exit(2);
}
