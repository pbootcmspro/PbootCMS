<?php

declare(strict_types=1);

/**
 * @suite contract
 * @covers 前台列表强制索引补建（pbootcmspro/PbootCMS-dev#438）
 *
 * ParserModel 用 FORCE INDEX / INDEXED BY 引用的索引，3.2.26 两份脚本都要能补建；
 * V3.2.5–V3.2.20 的 upsql() 按 explode(';') 切分后逐段执行，只含注释的片段会报错中止升级。
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

return TestAssert::runSuite(function () {
    echo "=== 脚本补建全部强制索引 ===\n";
    preg_match_all('/(?:FORCE INDEX \( |INDEXED BY\s+)`(\w+)`/', file_get_contents(APP_PATH . '/home/model/ParserModel.php'), $m);
    $names = array_values(array_unique($m[1]));
    TestAssert::same(3, count($names), 'MySQL 与 SQLite 引用同一组索引');
    foreach (array('mysql', 'sqlite') as $db) {
        $sql = file_get_contents(ROOT_PATH . 'script/' . $db . '-3.2.26-update.sql');
        foreach ($names as $name) {
            TestAssert::true((bool) preg_match('/CREATE (UNIQUE )?INDEX (IF NOT EXISTS )?' . $name . ' ON /', $sql), $db . ' 脚本补建 ' . $name);
        }

        echo "=== $db 脚本按分号切分后没有只含注释的片段 ===\n";
        foreach (explode(';', $sql) as $piece) {
            if (trim($piece) !== '') {
                TestAssert::false(trim((string) preg_replace('/^\s*--.*$/m', '', $piece)) === '', $db . ' 脚本注释中不得出现分号');
            }
        }
    }
});
