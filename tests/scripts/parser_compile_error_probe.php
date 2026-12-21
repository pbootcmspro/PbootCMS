<?php

/**
 * 子进程触发 Parser::compile 的 error() 退出。
 * argv: mode workDir
 * mode: missing-template | missing-include | empty-include | over-limit
 */

if ($argc < 3) {
    fwrite(STDERR, "usage: parser_compile_error_probe.php mode workDir\n");
    exit(2);
}

$mode = $argv[1];
$workReal = probe_work_dir($argv[2]);
if ($workReal === false) {
    fwrite(STDERR, "work dir refused\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
define('ROOT_PATH', $root . DIRECTORY_SEPARATOR);
define('APP_PATH', ROOT_PATH . 'apps');
define('CORE_PATH', ROOT_PATH . 'core');
define('CONF_PATH', $workReal . '/conf');
define('RUN_PATH', $workReal . '/run');
define('SITE_DIR', '');
define('CORE_DIR', '/core');
define('APP_VERSION', 'test');
define('RELEASE_TIME', 'test');
define('M', 'admin');

if (!is_dir(CONF_PATH) && !mkdir(CONF_PATH, 0777, true)) {
    fwrite(STDERR, "conf dir failed\n");
    exit(2);
}
if (!is_dir(RUN_PATH) && !mkdir(RUN_PATH, 0777, true)) {
    fwrite(STDERR, "run dir failed\n");
    exit(2);
}

require CORE_PATH . '/function/handle.php';
require CORE_PATH . '/function/helper.php';
require CORE_PATH . '/basic/Config.php';
require CORE_PATH . '/view/Parser.php';

switch ($mode) {
    case 'missing-template':
        \core\view\Parser::compile($workReal, $workReal . '/missing.html');
        break;
    case 'missing-include':
        file_put_contents($workReal . '/main.html', '{include file=missing.html}');
        \core\view\Parser::compile($workReal, $workReal . '/main.html');
        break;
    case 'empty-include':
        file_put_contents($workReal . '/empty.html', '');
        file_put_contents($workReal . '/main.html', '{include file=empty.html}');
        \core\view\Parser::compile($workReal, $workReal . '/main.html');
        break;
    case 'over-limit':
        $lines = array();
        for ($i = 0; $i < 50; $i++) {
            $name = 'i' . $i . '.html';
            file_put_contents($workReal . '/' . $name, 'x');
            $lines[] = '{include file=' . $name . '}';
        }
        file_put_contents($workReal . '/main.html', implode('', $lines));
        \core\view\Parser::compile($workReal, $workReal . '/main.html');
        break;
    default:
        fwrite(STDERR, "unknown mode\n");
        exit(2);
}

fwrite(STDOUT, "NO_ERROR\n");
exit(1);

/**
 * @param string $work
 * @return string|false
 */
function probe_work_dir($work)
{
    $tempRoot = realpath(sys_get_temp_dir());
    $workReal = realpath($work);
    if ($tempRoot === false || $workReal === false) {
        return false;
    }
    $tempNorm = rtrim(str_replace('\\', '/', $tempRoot), '/');
    $workNorm = str_replace('\\', '/', $workReal);
    if (stripos($workNorm, $tempNorm . '/') !== 0) {
        return false;
    }
    return $workReal;
}
