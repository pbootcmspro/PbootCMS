<?php

declare(strict_types=1);

/**
 * @suite contract
 * @covers apps/、core/ 的 PHP 不引用 Composer 的 vendor/ 目录
 *
 * 发布包不含 vendor/。运行时代码一旦 require 该目录，无 Composer 的环境会直接失败。
 * 只扫 PHP：core/extend/ueditor 的 JS 含 asset/vendor/ueditor/，那是编辑器资源路径。
 *
 * 运行：
 *   vendor/bin/phpunit --testsuite contract --filter=NoComposerVendor
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

/**
 * @return array<int, string>
 */
function composer_vendor_hits(): array
{
    $hits = array();
    $roots = array(
        'apps' => APP_PATH,
        'core' => CORE_PATH,
    );
    foreach ($roots as $label => $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (! $file->isFile() || substr($file->getFilename(), -4) !== '.php') {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            if ($src === false || (strpos($src, 'vendor/') === false && strpos($src, 'vendor\\') === false)) {
                continue;
            }
            $rel = $label . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $offset = 0;
            while (($pos = strpos($src, 'vendor/', $offset)) !== false) {
                $hits[] = $rel . ':' . (substr_count(substr($src, 0, $pos), "\n") + 1);
                $offset = $pos + 7;
            }
            $offset = 0;
            while (($pos = strpos($src, 'vendor\\', $offset)) !== false) {
                $hits[] = $rel . ':' . (substr_count(substr($src, 0, $pos), "\n") + 1);
                $offset = $pos + 7;
            }
        }
    }
    return $hits;
}

return TestAssert::runSuite(function () {
    echo "=== apps/、core/ 的 PHP 不引用 vendor/ ===\n";
    $hits = composer_vendor_hits();
    TestAssert::true(
        $hits === array(),
        'no vendor/ path in apps or core PHP' . ($hits === array() ? '' : ': ' . implode(', ', $hits))
    );
});
