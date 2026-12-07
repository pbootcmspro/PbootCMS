<?php

declare(strict_types=1);

/**
 * @suite contract
 * @covers Issue #389 在线升级字体文件须走 getFile，避免 /release 直链拿到首页 HTML
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

return TestAssert::runSuite(function () {
    echo "=== down() 中 \$types 不再包含字体扩展名 ===\n";

    $upgrade = file_get_contents(APP_PATH . '/admin/controller/system/UpgradeController.php');
    TestAssert::false($upgrade === false, 'UpgradeController readable');

    TestAssert::true(
        preg_match("/\\\$types\\s*=\\s*'([^']*)'/", $upgrade, $m) === 1,
        '$types assignment found'
    );
    $types = $m[1];

    TestAssert::false(
        preg_match('/\.ttf\|/i', $types) === 1,
        '$types excludes .ttf'
    );
    TestAssert::false(
        preg_match('/\.otf\|/i', $types) === 1,
        '$types excludes .otf'
    );
    TestAssert::true(
        preg_match('/\.zip\|/i', $types) === 1,
        '$types still includes .zip'
    );
});
