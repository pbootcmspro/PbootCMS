<?php

declare(strict_types=1);

/**
 * @suite contract
 * @covers docs/third-party.md 第三方代码清单与实际目录同步
 *
 * Issue #402：清单条目标题为仓库内实际路径，守护以下不变量：
 *  1. core/extend 一级目录、ueditor/third-party 子项与清单条目一致，增删目录必须同步清单
 *  2. 需求范围内的位置均有条目，条目路径真实存在
 *  3. 每个条目字段齐全，总表路径集合与条目一致，在线升级下发标注与被过滤目录及总表列一致
 *  4. 清单不含密钥、账号
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

return TestAssert::runSuite(function () {
    $doc = file_get_contents(ROOT_PATH . 'docs/third-party.md');
    TestAssert::false($doc === false, 'docs/third-party.md readable');
    $doc = str_replace("\r\n", "\n", (string) $doc);

    preg_match_all('/^### `([^`]+)` — .+$/m', $doc, $heads, PREG_OFFSET_CAPTURE);
    $entries = array();
    foreach ($heads[1] as $i => $head) {
        $start = $heads[0][$i][1];
        $next = preg_match('/^##/m', $doc, $m, PREG_OFFSET_CAPTURE, $start + 1) ? $m[0][1] : strlen($doc);
        $entries[$head[0]] = substr($doc, $start, $next - $start);
    }
    TestAssert::true(count($entries) > 0, '清单解析出条目');

    $listChildren = function ($dir) {
        $names = array();
        foreach (scandir($dir) as $name) {
            if ($name !== '.' && $name !== '..') {
                $names[] = $name;
            }
        }
        sort($names);
        return $names;
    };

    echo "=== core/extend 一级目录与清单一致 ===\n";

    $listed = array();
    foreach (array_keys($entries) as $path) {
        if (preg_match('#^core/extend/([^/]+)#', $path, $m)) {
            $listed[$m[1]] = true;
        }
    }
    $listed = array_keys($listed);
    sort($listed);
    $actual = array();
    foreach ($listChildren(CORE_PATH . '/extend') as $name) {
        if (is_dir(CORE_PATH . '/extend/' . $name)) {
            $actual[] = $name;
        }
    }
    TestAssert::same($actual, $listed, 'core/extend 一级目录集合与清单一致');

    echo "=== ueditor/third-party 子项与清单一致 ===\n";

    $prefix = 'core/extend/ueditor/third-party/';
    $listedThird = array();
    foreach (array_keys($entries) as $path) {
        if (strpos($path, $prefix) === 0) {
            $listedThird[] = substr($path, strlen($prefix));
        }
    }
    sort($listedThird);
    TestAssert::same($listChildren(CORE_PATH . '/extend/ueditor/third-party'), $listedThird, 'third-party 子项集合与清单一致');

    echo "=== 需求范围内的位置均有条目 ===\n";

    $required = array(
        'core/extend/code/Code.php',
        'core/extend/code/elephant.ttf',
        'core/extend/excel',
        'core/extend/qrcode',
        'core/extend/ueditor',
        'core/extend/ueditor/php',
        'core/extend/ueditor/third-party/jquery-1.10.2.js',
        'core/extend/ueditor/third-party/webuploader',
        'core/extend/ueditor/third-party/codemirror',
        'core/extend/ueditor/third-party/zeroclipboard',
        'core/extend/ueditor/third-party/clipboard',
        'core/extend/ueditor/third-party/SyntaxHighlighter',
        'apps/admin/view/default/js/jquery-3.7.1.min.js',
        'apps/admin/view/default/layui',
        'apps/admin/view/default/js/Sortable.min.js',
        'apps/admin/view/default/font-awesome',
        'template/default/bootstrap',
        'template/default/fileinput',
        'template/default/js/jquery-3.7.1.min.js',
        'template/default/swiper',
        'template/default/css/animate.css',
        'template/default/js/wow.min.js',
        'template/default/font-awesome'
    );
    foreach ($required as $path) {
        TestAssert::true(isset($entries[$path]), $path . ' 有条目');
    }

    echo "=== 总表与条目双向同步 ===\n";

    preg_match_all('/^\| `([^`]+)` \|.*\| (是|否) \|$/mu', $doc, $tableRows);
    $tablePaths = $tableRows[1];
    $tableFlags = $tableRows[2];
    $entryPaths = array_keys($entries);
    sort($tablePaths);
    sort($entryPaths);
    TestAssert::same($entryPaths, $tablePaths, '总表路径集合与条目路径集合一致');

    $tableByPath = array();
    foreach ($tableRows[1] as $i => $path) {
        $tableByPath[$path] = $tableRows[2][$i];
    }

    echo "=== 条目路径存在、字段齐全、下发标注一致 ===\n";

    $fields = array('用途', '上游', '版本', '许可', '本地改动', '随在线升级下发', '核对方式', '上次核对');
    foreach ($entries as $path => $body) {
        TestAssert::true(file_exists(ROOT_PATH . $path), $path . ' 路径存在');
        foreach ($fields as $field) {
            TestAssert::true(
                preg_match('/^- ' . $field . '：\S/mu', $body) === 1,
                $path . ' 含字段 ' . $field
            );
        }
        TestAssert::true(
            preg_match('/^- 上次核对：\d{4}-\d{2}-\d{2}$/m', $body) === 1,
            $path . ' 上次核对为日期'
        );
        $filtered = strpos($path, 'template/') === 0 || strpos($path, 'static/') === 0;
        $expected = $filtered ? '否' : '是';
        TestAssert::true(
            preg_match('/^- 随在线升级下发：' . $expected . '$/mu', $body) === 1,
            $path . ' 条目随在线升级下发标注为' . $expected
        );
        TestAssert::same($expected, $tableByPath[$path], $path . ' 总表随在线升级下发与条目一致');
    }

    echo "=== 不含密钥、账号 ===\n";

    TestAssert::same(0, preg_match('/(password|passwd|secret|token|api[_-]?key|密码|账号)\s*[:=：]/iu', $doc), '无凭据键值');
    TestAssert::same(0, preg_match('/\b(sk-[A-Za-z0-9]{16,}|AKIA[0-9A-Z]{16})\b/', $doc), '无疑似密钥');
});
