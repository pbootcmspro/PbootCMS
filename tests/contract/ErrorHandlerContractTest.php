<?php

declare(strict_types=1);

/**
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @suite contract
 * @covers core/basic/Basic.php core/log/LogError.php core/init.php 错误入口不变量
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

function error_handler_contract_method(string $src, string $method): string
{
    $pos = strpos($src, 'function ' . $method . '(');
    TestAssert::false($pos === false, "method $method found");
    if ($pos === false) {
        return '';
    }
    $next = strlen($src);
    foreach (array("\n    public static function ", "\n    private static function ", "\n    protected static function ") as $marker) {
        $cand = strpos($src, $marker, $pos + 1);
        if ($cand !== false && $cand < $next) {
            $next = $cand;
        }
    }
    return substr($src, $pos, $next - $pos);
}

return TestAssert::runSuite(function () {
    $basic = file_get_contents(CORE_PATH . '/basic/Basic.php');
    $log = file_get_contents(CORE_PATH . '/log/LogError.php');
    $init = file_get_contents(CORE_PATH . '/init.php');
    TestAssert::false($basic === false, 'Basic.php readable');
    TestAssert::false($log === false, 'LogError.php readable');
    TestAssert::false($init === false, 'init.php readable');
    if ($basic === false || $log === false || $init === false) {
        return;
    }

    echo "=== autoLoad returns on missing file and keeps OSS skip ===\n";
    $auto = error_handler_contract_method($basic, 'autoLoad');
    TestAssert::contains($auto, "'OSS'", 'OSS skip remains');
    $missingPos = strpos($auto, 'if (! file_exists($class_file))');
    $requirePos = strpos($auto, 'require $class_file;');
    TestAssert::true($missingPos !== false && $requirePos !== false && $missingPos < $requirePos, 'missing file branch stays before require');
    if ($missingPos !== false && $requirePos !== false) {
        $branch = substr($auto, $missingPos, $requirePos - $missingPos);
        TestAssert::contains($branch, 'return;', 'missing class file returns');
        TestAssert::true(strpos($branch, 'error(') === false, 'missing class file does not call error()');
    }

    echo "=== handlers log fatals without the reporting mask ===\n";
    $handler = error_handler_contract_method($basic, 'errorHandler');
    $shutdown = error_handler_contract_method($basic, 'shutdownFunction');
    TestAssert::contains($handler, 'return true;', 'handled errors suppress the PHP printer');
    TestAssert::true(strpos($handler, 'echo ') === false, 'errorHandler does not echo');
    TestAssert::contains($shutdown, 'self::report(', 'shutdown reports directly');
    TestAssert::true(strpos($shutdown, 'self::errorHandler(') === false, 'shutdown does not pass through the reporting mask');
    TestAssert::contains($basic, 'E_COMPILE_ERROR', 'compile errors stay in the fatal set');
    TestAssert::true(strpos($basic . $log, 'getTraceAsString') === false, 'traces do not use getTraceAsString');
    TestAssert::true(strpos($basic . $log, 'Log::') === false, 'error log does not use Log::');
    TestAssert::true(strpos($basic . $log, 'ay_syslog') === false, 'error log does not write ay_syslog');
    TestAssert::true(strpos($basic, "define('E_FATAL'") === false, 'fatal mask is not a runtime define');
    TestAssert::contains($log, "DOC_PATH . DATA_DIR . '/log/error/'", 'error log stays under data/log/error');
    TestAssert::contains($log, '@error_log(', 'unwritable log falls back to error_log');
    TestAssert::contains($basic, '@error_log(', 'missing log class falls back to error_log');

    echo "=== non-debug init turns display_errors off ===\n";
    $debugPos = strpos($init, "if (Config::get('debug'))");
    $elsePos = $debugPos === false ? false : strpos($init, '} else {', $debugPos);
    TestAssert::true($elsePos !== false, 'debug if has an else');
    if ($elsePos !== false) {
        $else = substr($init, $elsePos, 180);
        TestAssert::contains($else, "@ini_set('display_errors', '0')", 'non-debug disables display_errors');
        TestAssert::contains($else, 'error_reporting(E_ERROR)', 'non-debug reporting mask unchanged');
    }
});
