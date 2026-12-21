<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers core/log/TextLogReader.php
 *
 * feat #260：通用文本日志读取器（蜘蛛 / AI）路径、截断、解析与转义
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

require_once CORE_PATH . '/log/TextLogReader.php';

function textlog_reader_rmdir($dir)
{
    if (! is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            textlog_reader_rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function textlog_reader_tmp($prefix)
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . mt_rand(10000, 99999);
    if (! mkdir($dir, 0777, true) && ! is_dir($dir)) {
        throw new RuntimeException('cannot create tmp dir');
    }
    return $dir;
}

return TestAssert::runSuite(function () {
    $spiderBase = textlog_reader_tmp('pboot_textlog_spider_');
    $aiBase = textlog_reader_tmp('pboot_textlog_ai_');
    $errorBase = textlog_reader_tmp('pboot_textlog_error_');
    try {
        echo "=== type whitelist ===\n";

        TestAssert::true(\core\log\TextLogReader::isValidType('spider'), 'spider type ok');
        TestAssert::true(\core\log\TextLogReader::isValidType('ai'), 'ai type ok');
        TestAssert::true(\core\log\TextLogReader::isValidType('error'), 'error type ok');
        TestAssert::false(\core\log\TextLogReader::isValidType('system'), 'system type rejected');
        TestAssert::false(\core\log\TextLogReader::isValidType('../'), '../ type rejected');
        TestAssert::same(false, \core\log\TextLogReader::monthDir('system', 2026, 9, $spiderBase), 'invalid type monthDir false');

        echo "=== dayFile: integer date builds Y/Ym/Ymd.log ===\n";

        $file = \core\log\TextLogReader::dayFile('spider', 2026, 9, 16, $spiderBase);
        TestAssert::true(is_string($file), 'valid date returns path');
        $suffix = '/2026/202609/20260916.log';
        TestAssert::true(
            is_string($file) && substr($file, -strlen($suffix)) === $suffix,
            'path ends with Y/Ym/Ymd.log'
        );
        TestAssert::true(
            strpos($file, '/../') === false && strpos($file, '\\..\\') === false,
            'constructed path has no parent segment'
        );

        echo "=== dayFile/monthDir: reject invalid params ===\n";

        TestAssert::false(\core\log\TextLogReader::isValidYear((int) '../'), '(int) ../ is not a valid year');
        TestAssert::same(false, \core\log\TextLogReader::dayFile('spider', (int) '../', 9, 16, $spiderBase), '../ year rejected');
        TestAssert::same(false, \core\log\TextLogReader::dayFile('spider', (int) 'abc', 9, 16, $spiderBase), 'non-numeric year rejected');
        TestAssert::same(false, \core\log\TextLogReader::monthDir('spider', 2026, 13, $spiderBase), 'month 13 rejected');
        TestAssert::same(false, \core\log\TextLogReader::monthDir('spider', 2026, 0, $spiderBase), 'month 0 rejected');
        TestAssert::same(false, \core\log\TextLogReader::dayFile('spider', 2026, 9, 32, $spiderBase), 'day 32 rejected');
        TestAssert::same(false, \core\log\TextLogReader::dayFile('spider', 2026, 2, 30, $spiderBase), 'Feb 30 rejected');
        TestAssert::same(false, \core\log\TextLogReader::monthDir('spider', 0, 1, $spiderBase), 'year 0 rejected');
        TestAssert::false(
            \core\log\TextLogReader::isInsideBase($spiderBase . '/../passwd', $spiderBase),
            'parent path is outside base'
        );

        echo "=== listDays: only current month Ymd.log ===\n";

        $monthDir = \core\log\TextLogReader::monthDir('spider', 2026, 9, $spiderBase);
        TestAssert::true(is_string($monthDir), 'month dir path');
        TestAssert::true(mkdir($monthDir, 0777, true), 'create month dir');
        file_put_contents($monthDir . '/20260901.log', "a\n");
        file_put_contents($monthDir . '/20260916.log', "b\n");
        file_put_contents($monthDir . '/foo.log', "nope\n");
        file_put_contents($monthDir . '/20260831.log', "other month\n");
        $days = \core\log\TextLogReader::listDays('spider', 2026, 9, $spiderBase);
        TestAssert::same(array(16, 1), $days, 'days desc and ignore junk names');
        TestAssert::same(array(), \core\log\TextLogReader::listDays('spider', 2026, 8, $spiderBase), 'empty month is empty array');

        echo "=== parseLine spider: 7 cols and HTML escape ===\n";

        $row = \core\log\TextLogReader::parseLine(
            'spider',
            "2026-09-16 01:02:03\tBaidu\t/news\t1.1.1.1\tLinux\tChrome\t<script>alert(1)</script>"
        );
        TestAssert::same('2026-09-16 01:02:03', $row['time'], 'time column');
        TestAssert::same('Baidu', $row['spider'], 'spider column');
        TestAssert::same('/news', $row['url'], 'url column');
        TestAssert::same('1.1.1.1', $row['ip'], 'ip column');
        TestAssert::same('Linux', $row['os'], 'os column');
        TestAssert::same('Chrome', $row['browser'], 'browser column');
        TestAssert::same('&lt;script&gt;alert(1)&lt;/script&gt;', $row['ua'], 'ua escaped');
        TestAssert::notContains($row['ua'], '<script>', 'raw script tag not kept');

        $short = \core\log\TextLogReader::parseLine('spider', "only\ttwo");
        TestAssert::same(7, count($short), 'short line padded to 7');
        TestAssert::same('', $short['ua'], 'missing ua is empty');

        echo "=== parseLine ai: legacy line and structured fields ===\n";

        $aiRow = \core\log\TextLogReader::parseLine(
            'ai',
            '2026-09-17 12:00:00 [generate] provider=deepseek user=admin title=<b>Hi</b>'
        );
        TestAssert::same('2026-09-17 12:00:00', $aiRow['time'], 'ai time');
        TestAssert::same('generate', $aiRow['action'], 'ai action');
        TestAssert::same('deepseek', $aiRow['provider'], 'ai provider');
        TestAssert::same('admin', $aiRow['user'], 'ai user');
        TestAssert::same('title=&lt;b&gt;Hi&lt;/b&gt;', $aiRow['detail'], 'ai detail escaped');
        TestAssert::same('-', $aiRow['model_show'], 'legacy line has no model');
        TestAssert::same('-', $aiRow['scene_show'], 'legacy line has no scene');
        TestAssert::same('-', $aiRow['task_show'], 'legacy line has no task');

        $structured = \core\log\TextLogReader::parseLine(
            'ai',
            '2026-10-24 15:00:00 [error] provider=deepseek model=deepseek-v4-flash user=admin scene=rewrite task=continue configured=deepseek-v4-pro 正文为空'
        );
        TestAssert::same('error', $structured['action'], 'structured action');
        TestAssert::same('deepseek-v4-flash', $structured['model'], 'structured model');
        TestAssert::same('rewrite', $structured['scene'], 'structured scene');
        TestAssert::same('continue', $structured['task'], 'structured task');
        TestAssert::same('deepseek-v4-pro', $structured['configured'], 'structured configured model');
        TestAssert::same('deepseek-v4-flash（配置 deepseek-v4-pro）', $structured['model_show'], 'model show includes configured');
        TestAssert::same('文本处理', $structured['scene_show'], 'scene label');
        TestAssert::same('续写', $structured['task_show'], 'task label');
        TestAssert::same('正文为空', $structured['detail'], 'structured detail excludes fields');

        $raw = \core\log\TextLogReader::parseLine('ai', '<script>alert(1)</script>');
        TestAssert::same('&lt;script&gt;alert(1)&lt;/script&gt;', $raw['detail'], 'unmatched line escaped');
        TestAssert::same('', $raw['action'], 'unmatched action empty');

        echo "=== readTail: truncate past limit, exact limit no flag ===\n";

        $big = $monthDir . '/20260916.log';
        $buf = '';
        for ($i = 1; $i <= 2001; $i++) {
            $buf .= 'line-' . $i . "\n";
        }
        file_put_contents($big, $buf);
        $read = \core\log\TextLogReader::readTail('spider', $big, 2000, $spiderBase);
        TestAssert::true($read['exists'], 'file exists');
        TestAssert::true($read['truncated'], 'truncated flag');
        TestAssert::same(2000, count($read['lines']), 'keep 2000 lines');
        TestAssert::same(2000, $read['shown'], 'shown matches lines');
        TestAssert::same('line-2', $read['lines'][0], 'first kept is line 2');
        TestAssert::same('line-2001', $read['lines'][1999], 'last kept is file tail');

        $exact = $monthDir . '/20260903.log';
        $exactBuf = '';
        for ($i = 1; $i <= 2000; $i++) {
            $exactBuf .= 'exact-' . $i . "\n";
        }
        file_put_contents($exact, $exactBuf);
        $exactRead = \core\log\TextLogReader::readTail('spider', $exact, 2000, $spiderBase);
        TestAssert::true($exactRead['exists'], 'exact file exists');
        TestAssert::false($exactRead['truncated'], 'exactly 2000 lines not truncated');
        TestAssert::same(2000, $exactRead['shown'], 'exact shown is 2000');

        $smallFile = $monthDir . '/20260901.log';
        file_put_contents($smallFile, "one\ntwo\nthree\n");
        $small = \core\log\TextLogReader::readTail('spider', $smallFile, 2000, $spiderBase);
        TestAssert::false($small['truncated'], 'small file not truncated');
        TestAssert::same(array('one', 'two', 'three'), $small['lines'], 'small file all lines');
        TestAssert::same(3, $small['shown'], 'small shown is 3');

        $missing = \core\log\TextLogReader::readTail('spider', $spiderBase . '/2026/202609/20260999.log', 2000, $spiderBase);
        TestAssert::false($missing['exists'], 'missing file exists=false');
        TestAssert::same(array(), $missing['lines'], 'missing file no lines');

        $outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot_text_outside_' . mt_rand(1000, 9999) . '.log';
        file_put_contents($outside, "secret\n");
        $blocked = \core\log\TextLogReader::readTail('spider', $outside, 2000, $spiderBase);
        TestAssert::false($blocked['exists'], 'outside file not read');
        TestAssert::same(array(), $blocked['lines'], 'outside file yields no lines');
        @unlink($outside);

        $huge = $monthDir . '/20260902.log';
        file_put_contents($huge, str_repeat('x', 20000));
        $capped = \core\log\TextLogReader::readTail('spider', $huge, 2000, $spiderBase, 8192);
        TestAssert::true($capped['exists'], 'no-newline file exists');
        TestAssert::true($capped['truncated'], 'byte cap truncates');
        TestAssert::true(count($capped['lines']) <= 1, 'no-newline yields at most one line');
        TestAssert::same(count($capped['lines']), $capped['shown'], 'byte-cap shown matches lines');
        $cappedLen = isset($capped['lines'][0]) ? strlen($capped['lines'][0]) : 0;
        TestAssert::true($cappedLen > 0 && $cappedLen <= 8192, 'capped payload stays within maxBytes');

        $exactBytes = $monthDir . '/20260904.log';
        file_put_contents($exactBytes, str_repeat('y', 4096));
        $exactByteRead = \core\log\TextLogReader::readTail('spider', $exactBytes, 2000, $spiderBase, 4096);
        TestAssert::true($exactByteRead['exists'], 'exact-byte file exists');
        TestAssert::false($exactByteRead['truncated'], 'exactly maxBytes from start is not truncated');

        $emptyFile = $monthDir . '/20260905.log';
        file_put_contents($emptyFile, '');
        $emptyRead = \core\log\TextLogReader::readTail('spider', $emptyFile, 2000, $spiderBase);
        TestAssert::false($emptyRead['exists'], 'zero-byte file exists=false');
        TestAssert::same(0, $emptyRead['shown'], 'zero-byte shown is 0');

        $aiMonth = \core\log\TextLogReader::monthDir('ai', 2026, 9, $aiBase);
        TestAssert::true(mkdir($aiMonth, 0777, true), 'create ai month dir');
        $aiFile = $aiMonth . '/20260917.log';
        file_put_contents($aiFile, "a\nb\n");
        $aiRead = \core\log\TextLogReader::readTail('ai', $aiFile, 2000, $aiBase);
        TestAssert::true($aiRead['exists'], 'ai file readable via ai type');
        TestAssert::same(array('a', 'b'), $aiRead['lines'], 'ai lines');

        echo "=== resolveBase defaults by type ===\n";

        $src = file_get_contents(CORE_PATH . '/log/TextLogReader.php');
        TestAssert::contains($src, "'spider' => 'log/spider'", 'spider subdir mapped');
        TestAssert::contains($src, "'ai' => 'log/ai'", 'ai subdir mapped');
        TestAssert::contains($src, "'error' => 'log/error'", 'error subdir mapped');
        TestAssert::contains($src, 'ENT_SUBSTITUTE', 'error parse uses ENT_SUBSTITUTE');
        TestAssert::notContains($src, 'log/system', 'reader must not map system path');

        echo "=== controller / view contracts ===\n";

        $controller = file_get_contents(APP_PATH . '/admin/controller/system/SyslogController.php');
        TestAssert::false($controller === false, 'syslog controller readable');
        TestAssert::contains($controller, 'TextLogReader', 'uses TextLogReader');
        TestAssert::contains($controller, 'assignTextLogs', 'loads text logs via assignTextLogs');
        TestAssert::contains($controller, "get('tab', 'var')", 'tab via get');
        TestAssert::contains($controller, "in_array(\$tab, array(", 'tab whitelist');
        TestAssert::contains($controller, "get('year')", 'reads year via get()');
        TestAssert::contains($controller, '(int) $yearRaw', 'year is int-cast after get()');
        TestAssert::notContains($controller, "\$_GET['year']", 'does not read $_GET year directly');
        TestAssert::notContains($controller, "\$_GET['file']", 'no file param');
        TestAssert::notContains($controller, "\$_GET['path']", 'no path param');
        TestAssert::notContains($controller, 'hasY || $hasM || $hasD', 'dates must not switch tab');
        TestAssert::contains($controller, 'date_invalid', 'invalid date flag');
        TestAssert::contains($controller, '! $emptyMonth', 'skip day view when month empty');
        TestAssert::contains($controller, "\$tab === 'sys'", 'sys tab loads DB only when active');
        TestAssert::contains($controller, "assign('text_tab'", 'assigns shared text_tab for template');
        TestAssert::notContains($controller, 'SpiderLogReader', 'no SpiderLogReader');
        TestAssert::notContains($controller, 'AiLogReader', 'no AiLogReader');
        TestAssert::false(file_exists(APP_PATH . '/admin/controller/system/SpiderlogController.php'), 'no SpiderlogController');
        TestAssert::false(file_exists(CORE_PATH . '/log/SpiderLogReader.php'), 'no SpiderLogReader file');
        TestAssert::false(file_exists(CORE_PATH . '/log/AiLogReader.php'), 'no AiLogReader file');

        TestAssert::contains($controller, "get('code')", 'reads code via get');
        TestAssert::notContains($controller, "get('code', 'var')", 'code not filtered as var');
        TestAssert::contains($controller, 'findErrorById', 'looks up error by id');
        TestAssert::contains($controller, 'parseErrorId', 'validates error id');
        TestAssert::contains($controller, "'error'", 'error tab in whitelist');

        $view = file_get_contents(APP_PATH . '/admin/view/default/system/syslog.html');
        TestAssert::contains((string) $view, 'lay-id="t2"', 'spider tab');
        TestAssert::contains((string) $view, 'lay-id="t3"', 'AI tab');
        TestAssert::contains((string) $view, 'lay-id="t4"', 'error tab');
        TestAssert::contains((string) $view, '错误日志', 'error tab label');
        TestAssert::contains((string) $view, "system/syslog_text.html", 'shared text log partial');
        TestAssert::true(file_exists(APP_PATH . '/admin/view/default/system/syslog_text.html'), 'syslog_text partial exists');

        $textView = file_get_contents(APP_PATH . '/admin/view/default/system/syslog_text.html');
        TestAssert::contains((string) $textView, '{$pathinfo}', 'framework pathinfo');
        TestAssert::contains((string) $textView, 'name="tab" value="{$text_tab}"', 'form keeps current tab');
        TestAssert::contains((string) $textView, '日期参数无效', 'invalid date tip');
        TestAssert::contains((string) $textView, '该月无日志', 'empty month tip');
        TestAssert::contains((string) $textView, '该日期无日志', 'empty day tip');
        TestAssert::contains((string) $textView, '{$text_shown}', 'truncate uses shown');
        TestAssert::contains((string) $textView, '{if([$text_show_day])}', 'day block nested under month');
        TestAssert::contains((string) $textView, '[value->model_show]', 'ai table shows model');
        TestAssert::contains((string) $textView, '[value->scene_show]', 'ai table shows scene');
        TestAssert::contains((string) $textView, '[value->task_show]', 'ai table shows task');
        TestAssert::contains((string) $textView, '>模型<', 'ai table model header');
        TestAssert::contains((string) $textView, '>任务<', 'ai table task header');
        TestAssert::notContains((string) $textView, '最后 2000 行', 'truncate tip not hardcoded 2000');
        TestAssert::contains((string) $textView, 'name="code"', 'error code input');
        TestAssert::contains((string) $textView, '编号格式不正确', 'invalid code tip');
        TestAssert::contains((string) $textView, "system/syslog_error_table.html", 'error table partial included');
        TestAssert::same(2, substr_count((string) $textView, "system/syslog_error_table.html"), 'search and browse share one table partial');
        TestAssert::contains((string) $textView, 'PHP 错误日志', 'php error log hint');
        TestAssert::notContains((string) $textView, '清空', 'no clear on text logs');
        TestAssert::notContains((string) $textView, '下载', 'no download on text logs');

        $errorTable = file_get_contents(APP_PATH . '/admin/view/default/system/syslog_error_table.html');
        TestAssert::true($errorTable !== false, 'error table partial exists');
        TestAssert::contains((string) $errorTable, '首次出现', 'first-seen column');
        TestAssert::contains((string) $errorTable, '<details', 'trace collapsed');
        TestAssert::contains((string) $errorTable, '{if($value->has_trace)}', 'trace uses has_trace');

        $route = file_get_contents(APP_PATH . '/common/route.php');
        TestAssert::notContains((string) $route, 'Spiderlog', 'no Spiderlog route');

        $mysqlSql = @file_get_contents(ROOT_PATH . 'script/mysql-3.2.27-update.sql');
        if ($mysqlSql !== false) {
            TestAssert::notContains($mysqlSql, 'M1102', 'no M1102 menu in mysql update');
            TestAssert::notContains($mysqlSql, '/admin/Spiderlog/index', 'no Spiderlog menu url in mysql update');
        }
        $sqliteSql = @file_get_contents(ROOT_PATH . 'script/sqlite-3.2.27-update.sql');
        if ($sqliteSql !== false) {
            TestAssert::notContains($sqliteSql, 'M1102', 'no M1102 menu in sqlite update');
            TestAssert::notContains($sqliteSql, '/admin/Spiderlog/index', 'no Spiderlog menu url in sqlite update');
        }
        $dump = file_get_contents(ROOT_PATH . 'static/backup/sql/pbootcms.sql');
        TestAssert::notContains((string) $dump, "'M1102'", 'seed dump has no spider log menu');
        echo "=== dayFile error type path ===\n";

        $errorFile = \core\log\TextLogReader::dayFile('error', 2026, 12, 15, $errorBase);
        TestAssert::true(is_string($errorFile), 'error dayFile returns path');
        $errorSuffix = '/2026/202612/20261215.log';
        TestAssert::true(
            is_string($errorFile) && substr($errorFile, -strlen($errorSuffix)) === $errorSuffix,
            'error path ends with Y/Ym/Ymd.log'
        );

        echo "=== parseLine error: 6 cols, trace split, HTML escape ===\n";

        $errorRow = \core\log\TextLogReader::parseLine(
            'error',
            "2026-12-15 10:43:00\t20261215104300-abcdef\tE_ERROR\t/app.php:10\tFailed\t#0 /a.php(1): foo() | #1 /b.php(2): bar()"
        );
        TestAssert::same('2026-12-15 10:43:00', $errorRow['time'], 'error time');
        TestAssert::same('20261215104300-abcdef', $errorRow['id'], 'error id');
        TestAssert::same('E_ERROR', $errorRow['level'], 'error level');
        TestAssert::same('/app.php:10', $errorRow['location'], 'error location');
        TestAssert::same('Failed', $errorRow['message'], 'error message');
        TestAssert::same(1, $errorRow['has_trace'], 'has_trace when frames exist');
        TestAssert::same("#0 /a.php(1): foo()\n#1 /b.php(2): bar()", $errorRow['trace'], 'trace frames split by newline');

        $noTrace = \core\log\TextLogReader::parseLine(
            'error',
            "2026-12-15 10:43:00\t20261215104300-abcdef\tE_ERROR\t/app.php:10\tFailed\t-"
        );
        TestAssert::same(0, $noTrace['has_trace'], 'dash trace is not expandable');
        TestAssert::same('-', $noTrace['trace'], 'dash trace kept');

        $shortError = \core\log\TextLogReader::parseLine('error', "only\ttwo");
        TestAssert::same('', $shortError['message'], 'short error line pads message');
        TestAssert::same(0, $shortError['has_trace'], 'short error line has no trace');
        TestAssert::same(7, count($shortError), 'error row has 7 keys');

        $xss = \core\log\TextLogReader::parseLine(
            'error',
            "2026-12-15 10:43:00\t20261215104300-abcdef\tE_ERROR\t/app.php:10\t<script>alert(1)</script>\t#0 <b>x</b>()"
        );
        TestAssert::same('&lt;script&gt;alert(1)&lt;/script&gt;', $xss['message'], 'error message escaped');
        TestAssert::notContains($xss['message'], '<script>', 'raw script not kept in message');
        TestAssert::same('#0 &lt;b&gt;x&lt;/b&gt;()', $xss['trace'], 'trace escaped');
        TestAssert::same(1, $xss['has_trace'], 'html trace still expandable');

        $badUtf = "ok\xff<script>x";
        $badRow = \core\log\TextLogReader::parseLine(
            'error',
            "2026-12-15 10:43:00\t20261215104300-abcdef\tE_ERROR\t/app.php:10\t" . $badUtf . "\t-"
        );
        TestAssert::true($badRow['message'] !== '', 'invalid utf8 message is not empty');
        TestAssert::contains($badRow['message'], 'ok', 'invalid utf8 keeps surrounding text');
        TestAssert::contains($badRow['message'], '&lt;script&gt;', 'invalid utf8 still escapes html');
        TestAssert::contains($badRow['message'], "\xEF\xBF\xBD", 'invalid utf8 becomes replacement char');
        TestAssert::notContains($badRow['message'], '<script>', 'raw script not kept with invalid utf8');

        echo "=== parseErrorId whitelist ===\n";

        $okId = '20261215104300-abcdef';
        $parsedId = \core\log\TextLogReader::parseErrorId($okId);
        TestAssert::same(array('year' => 2026, 'month' => 12, 'day' => 15), $parsedId, 'valid id yields date');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId(''), 'empty id rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId('../'), '../ rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId('../../etc/passwd'), 'path id rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId(str_repeat('a', 100)), 'overlong id rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId('20261215104300-ABCDEF'), 'uppercase hex rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId("20261215104300-abcdef\n"), 'trailing newline rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId('20260230000000-abcdef'), 'invalid calendar date rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId('20261215240000-abcdef'), 'hour 24 rejected');
        TestAssert::same(false, \core\log\TextLogReader::parseErrorId(array('x')), 'non-string rejected');

        echo "=== findErrorById: beyond 2000 lines, missing, invalid ===\n";

        $errorMonth = \core\log\TextLogReader::monthDir('error', 2026, 12, $errorBase);
        TestAssert::true(mkdir($errorMonth, 0777, true), 'create error month dir');
        $errorDay = $errorMonth . '/20261215.log';
        $firstId = '20261215000000-aaaaaa';
        $lastId = '20261215235959-ffffff';
        $missingId = '20261215111111-bbbbbb';
        $buf = "2026-12-15 00:00:00\t" . $firstId . "\tE_ERROR\t/app.php:1\tfirst-msg\t-\n";
        for ($i = 1; $i <= 2500; $i++) {
            $buf .= "2026-12-15 00:00:00\t20261215000000-" . sprintf('%06x', $i) . "\tE_ERROR\t/app.php:1\tmsg" . $i . "\t-\n";
        }
        $buf .= "2026-12-15 23:59:59\t" . $lastId . "\tE_WARNING\t/app.php:9\tlast-msg\t#0 /z.php(1): z()\n";
        file_put_contents($errorDay, $buf);

        $firstFound = \core\log\TextLogReader::findErrorById($firstId, $errorBase);
        TestAssert::true($firstFound['valid'], 'first id valid');
        TestAssert::true($firstFound['exists'], 'day file exists');
        TestAssert::true($firstFound['found'], 'first line found beyond tail window');
        TestAssert::same('first-msg', $firstFound['row']['message'], 'first line message');
        TestAssert::same(2026, $firstFound['date']['year'], 'first id year');
        TestAssert::same(12, $firstFound['date']['month'], 'first id month');
        TestAssert::same(15, $firstFound['date']['day'], 'first id day');

        $tailRead = \core\log\TextLogReader::readTail('error', $errorDay, 2000, $errorBase);
        TestAssert::true($tailRead['truncated'], '2500 lines truncated in tail');
        $tailIds = array();
        foreach (\core\log\TextLogReader::parseLines('error', $tailRead['lines']) as $tailRow) {
            $tailIds[] = $tailRow['id'];
        }
        TestAssert::false(in_array($firstId, $tailIds, true), 'tail omits first id');

        $lastFound = \core\log\TextLogReader::findErrorById($lastId, $errorBase);
        TestAssert::true($lastFound['found'], 'last line found');
        TestAssert::same('last-msg', $lastFound['row']['message'], 'last line message');
        TestAssert::same(1, $lastFound['row']['has_trace'], 'last line has trace');

        $miss = \core\log\TextLogReader::findErrorById($missingId, $errorBase);
        TestAssert::true($miss['valid'], 'missing id format ok');
        TestAssert::true($miss['exists'], 'missing id still opens file');
        TestAssert::false($miss['found'], 'missing id not found');
        TestAssert::same(null, $miss['row'], 'missing id has no row');

        $noFile = \core\log\TextLogReader::findErrorById('20261216000000-cccccc', $errorBase);
        TestAssert::true($noFile['valid'], 'other-day id valid');
        TestAssert::false($noFile['exists'], 'other-day file missing');
        TestAssert::false($noFile['found'], 'other-day not found');

        $badLookup = \core\log\TextLogReader::findErrorById('../', $errorBase);
        TestAssert::false($badLookup['valid'], 'invalid id skips lookup');
        TestAssert::false($badLookup['exists'], 'invalid id does not open file');
        TestAssert::false($badLookup['found'], 'invalid id not found');

        $newlineLookup = \core\log\TextLogReader::findErrorById($firstId . "\n", $errorBase);
        TestAssert::false($newlineLookup['valid'], 'newline id does not scan file');
        TestAssert::false($newlineLookup['found'], 'newline id not found even if file has id');
    } finally {
        textlog_reader_rmdir($spiderBase);
        textlog_reader_rmdir($aiBase);
        textlog_reader_rmdir($errorBase);
    }
});
