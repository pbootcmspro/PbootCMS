<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers tests/support/DatabaseTestSupport.php
 * @covers tests/scripts/db_error_mode_probe.php
 *
 * db_error_mode_probe 子进程产物（data/ 测试库、阻塞文件、临时 RUN_PATH 与 error_log）
 * 必须在 db_run_probe() 返回前删除，含 error()/exit 致命退出路径；且只删确定路径。
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

require_once TEST_ROOT . 'support/DatabaseTestSupport.php';

return TestAssert::runSuite(function () {
    $tracked = ROOT_PATH . 'data' . DIRECTORY_SEPARATOR . 'pbootcms.db';
    $trackedExists = is_file($tracked);
    $trackedHash = $trackedExists ? md5_file($tracked) : '';
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR;
    $data = ROOT_PATH . 'data' . DIRECTORY_SEPARATOR;

    echo "=== W whitelist ===\n";

    TestAssert::false(db_probe_artifact_allowed($tracked), 'W1 pbootcms.db never allowed');
    TestAssert::false(db_probe_artifact_allowed($data . 'index.html'), 'W1 data/index.html never allowed');
    TestAssert::false(db_probe_artifact_allowed($data . '.htaccess'), 'W1 data/.htaccess never allowed');
    TestAssert::false(db_probe_artifact_allowed($data . 'db_error_mode_crud_sqlite_1.db'), 'W2 non-probe test db rejected');
    TestAssert::false(db_probe_artifact_allowed($data . 'db_error_mode_probe_1_2.db.bak'), 'W2 suffix variant rejected');
    TestAssert::false(db_probe_artifact_allowed($data . 'pdo_sqlite_block_x'), 'W2 non-numeric blocker rejected');
    TestAssert::false(db_probe_artifact_allowed($tmp . 'pboot_other_1'), 'W2 unrelated temp entry rejected');
    TestAssert::false(db_probe_artifact_allowed($tmp . 'pboot_db_probe_1.db'), 'W2 RUN_PATH lookalike rejected');
    TestAssert::false(db_probe_artifact_allowed(ROOT_PATH . 'pdo_sqlite_block_1'), 'W3 outside data/ rejected');
    TestAssert::false(db_probe_artifact_allowed($data . '..' . DIRECTORY_SEPARATOR . 'pdo_sqlite_block_1'), 'W3 traversal rejected');
    TestAssert::false(db_probe_artifact_allowed(''), 'W3 empty rejected');

    TestAssert::true(db_probe_artifact_allowed($data . 'db_error_mode_probe_12_12.db'), 'W4 sqlite probe db allowed');
    TestAssert::true(db_probe_artifact_allowed($data . 'db_error_mode_pdo_errmode_12_12.db'), 'W4 pdo errmode db allowed');
    TestAssert::true(db_probe_artifact_allowed($data . 'pdo_sqlite_block_12'), 'W4 blocker allowed');
    TestAssert::true(db_probe_artifact_allowed($tmp . 'pboot_db_probe_12'), 'W4 RUN_PATH allowed');
    TestAssert::true(db_probe_artifact_allowed($tmp . 'pboot_sql_err_12.log'), 'W4 error_log allowed');

    echo "=== P probe artifacts removed after child exit ===\n";

    $cases = array(
        array('conn_pdo_sqlite', array(), 'pdo_sqlite', 2),
        array('sql_error_hard', array(), 'sqlite3', 3),
        array('sql_error_after_soft', array(), 'sqlite3', 3),
        array('sql_error_public', array('0'), 'sqlite3', 3),
        array('pdo_errmode', array(), 'pdo_sqlite', 2),
        array('failsoft_open_then_exit', array(), '', 1)
    );
    $dataBefore = scandir($data);
    foreach ($cases as $case) {
        list($mode, $args, $ext, $expected) = $case;
        if ($ext !== '' && ! extension_loaded($ext)) {
            echo "SKIP: $mode needs $ext\n";
            continue;
        }
        $r = db_run_probe($mode, $args);
        TestAssert::same($expected, count($r['artifacts']), "P $mode declared artifact count");
        TestAssert::false(strpos($r['stdout'], 'PROBE_ARTIFACT=') !== false, "P $mode markers stripped from stdout");
        foreach ($r['artifacts'] as $path) {
            TestAssert::true(db_probe_artifact_allowed($path), "P $mode artifact is whitelisted: " . basename($path));
            TestAssert::false(file_exists($path), "P $mode artifact removed: " . basename($path));
        }
    }
    TestAssert::same($dataBefore, scandir($data), 'P data/ listing unchanged after probes');

    echo "=== T tracked default database untouched ===\n";

    TestAssert::same($trackedExists, is_file($tracked), 'T pbootcms.db existence unchanged');
    if ($trackedExists) {
        TestAssert::same($trackedHash, md5_file($tracked), 'T pbootcms.db content unchanged');
    }
});
