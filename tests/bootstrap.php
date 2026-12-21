<?php

declare(strict_types=1);

define('TEST_ROOT', dirname(__FILE__) . DIRECTORY_SEPARATOR);
define('ROOT_PATH', dirname(TEST_ROOT) . DIRECTORY_SEPARATOR);
define('APP_PATH', ROOT_PATH . 'apps');
define('CORE_PATH', ROOT_PATH . 'core');

require CORE_PATH . '/function/handle.php';
require CORE_PATH . '/function/helper.php';
require CORE_PATH . '/basic/Controller.php';
require APP_PATH . '/home/controller/ParserController.php';

require TEST_ROOT . 'support/Assert.php';
require TEST_ROOT . 'support/ParserControllerHarness.php';
require TEST_ROOT . 'support/ConfigStub.php';
require TEST_ROOT . 'support/IframeSanitizeHarness.php';
require TEST_ROOT . 'fixtures/security/PbootIfBypassPayloads.php';
require TEST_ROOT . 'fixtures/security/IframeSanitizePayloads.php';
require TEST_ROOT . 'fixtures/security/AreaInputPayloads.php';
require TEST_ROOT . 'fixtures/security/TitleDescPayloads.php';
require TEST_ROOT . 'fixtures/security/StatisticalSanitizePayloads.php';

/**
 * 读 config/database.php 的 MySQL 测试会改写库中数据，只在库名含 test 或 init 的专用测试库上运行，
 * 与 PBOOT_TEST_MYSQL_URL 的约定一致；不满足时每个进程只输出一次 SKIP 原因
 */
function test_mysql_dbname_allowed($dbname): bool
{
    static $reported = false;
    if (preg_match('/test|init/i', (string) $dbname)) {
        return true;
    }
    if (! $reported) {
        echo "SKIP: config/database.php dbname must contain test or init to run MySQL tests\n";
        $reported = true;
    }
    return false;
}
