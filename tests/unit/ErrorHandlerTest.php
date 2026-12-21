<?php

declare(strict_types=1);

/**
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @suite unit
 * @covers core/basic/Basic.php 错误入口、core/log/LogError.php
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

/**
 * @return array{stdout:string,stderr:string,exit_code:int}
 */
function error_handler_run_probe(string $mode, string $doc, bool $debug, bool $ajax, string $displayErrors): array
{
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
    $script = TEST_ROOT . 'scripts' . DIRECTORY_SEPARATOR . 'error_handler_probe.php';
    $args = array(
        '-d',
        'display_errors=' . $displayErrors,
        '-d',
        'error_log=' . $doc . '/php_error.log',
        $script,
        $mode,
        $doc,
        $debug ? '1' : '0',
        $ajax ? '1' : '0'
    );
    $cmd = $php . ' ' . implode(' ', array_map('escapeshellarg', $args));

    $descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $pipes = array();
    $proc = proc_open($cmd, $descriptors, $pipes);
    if ($proc === false || (! is_resource($proc) && ! is_object($proc))) {
        return array('stdout' => '', 'stderr' => '', 'exit_code' => -1);
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return array(
        'stdout' => is_string($stdout) ? $stdout : '',
        'stderr' => is_string($stderr) ? $stderr : '',
        'exit_code' => (int) proc_close($proc)
    );
}

function error_handler_temp_dir(): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot-err-' . str_replace('.', '', uniqid('', true));
    if (! mkdir($dir, 0777, true) && ! is_dir($dir)) {
        TestAssert::true(false, 'temp dir created');
    }
    return str_replace('\\', '/', $dir);
}

function error_handler_rmdir(string $dir)
{
    if (! is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (! is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            error_handler_rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function error_handler_id(string $stdout): string
{
    if (preg_match('/(\d{14}-[0-9a-f]{6})/', $stdout, $m)) {
        return $m[1];
    }
    return '';
}

/**
 * @return array<int,string>
 */
function error_handler_log_files(string $doc): array
{
    $files = glob($doc . '/data/log/error/*/*/*.log');
    if (! is_array($files)) {
        return array();
    }
    sort($files);
    return $files;
}

/**
 * @return array<int,string>|null
 */
function error_handler_log_row(string $text, string $id)
{
    $lines = preg_split('/\r\n|\n|\r/', $text);
    if (! is_array($lines)) {
        return null;
    }
    foreach ($lines as $line) {
        if ($line !== '' && strpos($line, $id) !== false) {
            return explode("\t", $line);
        }
    }
    return null;
}

/**
 * @return array<string,mixed>|null
 */
function error_handler_json(string $stdout)
{
    if (! preg_match('/\{.*\}/s', $stdout, $m)) {
        return null;
    }
    $decoded = json_decode($m[0], true);
    return is_array($decoded) ? $decoded : null;
}

function error_handler_assert_hidden(string $stdout, string $stderr, string $doc, string $msg)
{
    $root = rtrim(str_replace('\\', '/', ROOT_PATH), '/');
    $needles = array($doc, $root, str_replace('/', '\\', $root), 'include_path', 'include_sentinel', 'SECRET_ARG_xyz');
    foreach ($needles as $needle) {
        if ($needle === '') {
            continue;
        }
        $hit = strpos($stdout, $needle);
        TestAssert::true($hit === false, $msg . ' stdout hides ' . $needle . ($hit === false ? '' : ' near ' . substr($stdout, max(0, $hit - 40), 120)));
        $hitErr = strpos($stderr, $needle);
        TestAssert::true($hitErr === false, $msg . ' stderr hides ' . $needle . ($hitErr === false ? '' : ' near ' . substr($stderr, max(0, $hitErr - 40), 120)));
    }
}

/**
 * @param array<int,string> $row
 */
function error_handler_assert_row(array $row, string $id, string $level, string $logFile, string $msg)
{
    TestAssert::same(6, count($row), $msg . ' 6 columns');
    TestAssert::true(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $row[0]) === 1, $msg . ' time column');
    TestAssert::same($id, $row[1], $msg . ' id column');
    TestAssert::true(preg_match('/^\d{14}-[0-9a-f]{6}$/', $row[1]) === 1, $msg . ' id format');
    TestAssert::same($level, $row[2], $msg . ' level');
    TestAssert::same(substr($id, 0, 8), basename($logFile, '.log'), $msg . ' id date matches log file');
    TestAssert::true(strpos($row[3], ':') !== false, $msg . ' file:line');
    TestAssert::true(strpos($row[4], 'SECRET_ARG_xyz') === false, $msg . ' message hides args');
    TestAssert::true(strpos($row[5], 'SECRET_ARG_xyz') === false, $msg . ' trace hides args');
    TestAssert::true(strpos($row[5], "\n") === false && strpos($row[4], "\n") === false, $msg . ' fields are single line');
}

return TestAssert::runSuite(function () {
    $fatalModes = array(
        'exception' => array('level' => 'EXCEPTION', 'detail' => 'boom line tab', 'hidden' => 'boom'),
        'undef_func' => array('level' => '', 'detail' => 'not_a_real_function_probe', 'hidden' => 'not_a_real_function_probe'),
        'require_missing' => array('level' => '', 'detail' => 'include_sentinel', 'hidden' => 'missing_require.php'),
        'memory' => array('level' => 'ERROR', 'detail' => 'Allowed memory size', 'hidden' => 'Allowed memory size'),
        'redeclare' => array('level' => 'COMPILE_ERROR', 'detail' => 'Cannot redeclare', 'hidden' => 'Cannot redeclare'),
        'deep_trace' => array('level' => 'EXCEPTION', 'detail' => 'probe deep trace', 'hidden' => 'probe deep trace'),
        'user_error' => array('level' => 'USER_ERROR', 'detail' => 'probe user error', 'hidden' => 'CONTINUED')
    );

    foreach ($fatalModes as $mode => $expect) {
        foreach (array(false, true) as $ajax) {
            foreach (array('0', '1') as $displayErrors) {
                $label = $mode . ($ajax ? ' ajax' : ' html') . ' display_errors=' . $displayErrors;
                echo "=== non-debug $label ===\n";
                $doc = error_handler_temp_dir();
                try {
                    $result = error_handler_run_probe($mode, $doc, false, $ajax, $displayErrors);
                    $stdout = $result['stdout'];
                    error_handler_assert_hidden($stdout, $result['stderr'], $doc, $label);
                    TestAssert::true(strpos($stdout, '系统运行错误，请稍后重试或联系管理员！') !== false, $label . ' generic message');
                    TestAssert::true(strpos($stdout, $expect['hidden']) === false, $label . ' hides detail');
                    $id = error_handler_id($stdout);
                    TestAssert::true($id !== '', $label . ' shows error id');
                    if ($ajax) {
                        $json = error_handler_json($stdout);
                        TestAssert::true(is_array($json), $label . ' json body');
                        TestAssert::same(0, isset($json['code']) ? (int) $json['code'] : -1, $label . ' json code 0');
                        TestAssert::true(is_string(isset($json['data']) ? $json['data'] : null) && strpos((string) $json['data'], $id) !== false, $label . ' json keeps id');
                    }
                    $files = error_handler_log_files($doc);
                    TestAssert::same(1, count($files), $label . ' one log file');
                    if (count($files) === 1 && $id !== '') {
                        $text = (string) file_get_contents($files[0]);
                        $row = error_handler_log_row($text, $id);
                        TestAssert::true(is_array($row), $label . ' log contains id');
                        if (is_array($row)) {
                            $level = $expect['level'] !== '' ? $expect['level'] : $row[2];
                            error_handler_assert_row($row, $id, $level, $files[0], $label);
                            TestAssert::true(strpos($row[4], $expect['detail']) !== false, $label . ' log keeps detail');
                            if ($mode === 'exception') {
                                TestAssert::same('Exception: boom line tab', $row[4], $label . ' sanitized message');
                                TestAssert::true(strpos($row[5], ' | ') !== false, $label . ' trace separator');
                                TestAssert::true(strpos($row[5], 'probe_inner()') !== false && strpos($row[5], 'probe_outer()') !== false, $label . ' trace functions');
                            }
                            if ($mode === 'deep_trace') {
                                TestAssert::same(10, count(explode(' | ', $row[5])), $label . ' trace is capped');
                            }
                            if ($mode === 'user_error') {
                                TestAssert::true(strpos($text, 'probe masked warning') === false, $label . ' masked warning is not logged');
                            }
                            if ($mode === 'memory' || $mode === 'redeclare') {
                                TestAssert::same('-', $row[5], $label . ' shutdown trace has no args');
                            }
                        }
                    }
                    $phpLog = $doc . '/php_error.log';
                    $phpText = is_file($phpLog) ? (string) file_get_contents($phpLog) : '';
                    TestAssert::true(strpos($phpText, '[PbootCMS][error]') === false, $label . ' does not fall back to error_log');
                } finally {
                    error_handler_rmdir($doc);
                }
            }
        }
    }

    echo "=== signature compile error when PHP 8+ ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('signature', $doc, false, false, '1');
        if (strpos($result['stdout'], 'SKIP_SIGNATURE') !== false) {
            echo "SKIP: signature fatal is PHP 8+\n";
        } else {
            error_handler_assert_hidden($result['stdout'], $result['stderr'], $doc, 'signature');
            TestAssert::true(strpos($result['stdout'], '系统运行错误，请稍后重试或联系管理员！') !== false, 'signature generic message');
            TestAssert::true(strpos($result['stdout'], 'compatible') === false, 'signature hides detail');
            $id = error_handler_id($result['stdout']);
            $files = error_handler_log_files($doc);
            TestAssert::same(1, count($files), 'signature one log file');
            if (count($files) === 1 && $id !== '') {
                $row = error_handler_log_row((string) file_get_contents($files[0]), $id);
                TestAssert::true(is_array($row), 'signature log row');
                if (is_array($row)) {
                    error_handler_assert_row($row, $id, 'COMPILE_ERROR', $files[0], 'signature');
                    TestAssert::true(strpos($row[4], 'compatible') !== false, 'signature log keeps detail');
                }
            }
        }
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== unwritable log dir falls back to error_log ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('unwritable', $doc, false, false, '1');
        error_handler_assert_hidden($result['stdout'], $result['stderr'], $doc, 'unwritable');
        TestAssert::true(strpos($result['stdout'], '系统运行错误，请稍后重试或联系管理员！') !== false, 'unwritable generic message');
        $id = error_handler_id($result['stdout']);
        TestAssert::true($id !== '', 'unwritable shows id');
        TestAssert::true(is_file($doc . '/data/log/error'), 'blocked error path stays a file');
        TestAssert::false(is_dir($doc . '/data/log/error'), 'blocked error path is not a directory');
        TestAssert::same(0, count(error_handler_log_files($doc)), 'unwritable writes no error log file');
        $phpText = is_file($doc . '/php_error.log') ? (string) file_get_contents($doc . '/php_error.log') : '';
        TestAssert::true(strpos($phpText, '[PbootCMS][error]') !== false, 'unwritable uses error_log');
        TestAssert::true($id !== '' && strpos($phpText, $id) !== false, 'error_log keeps id');
        TestAssert::true(strpos($phpText, 'boom line tab') !== false, 'error_log keeps detail');
        TestAssert::true(strpos($phpText, 'SECRET_ARG_xyz') === false, 'error_log hides args');
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== same error is logged once a day and keeps the first id ===\n";
    $doc = error_handler_temp_dir();
    try {
        $ids = array();
        foreach (array(array('repeat_a', false), array('repeat_a', false), array('repeat_b', false), array('repeat_a', true)) as $run) {
            $result = error_handler_run_probe($run[0], $doc, false, $run[1], '0');
            $ids[] = error_handler_id($result['stdout']);
        }
        TestAssert::true($ids[0] !== '', 'repeat shows id');
        TestAssert::same($ids[0], $ids[1], 'repeated error keeps the first id');
        TestAssert::same($ids[0], $ids[3], 'repeated error keeps the first id after other errors');
        TestAssert::true($ids[2] !== '' && $ids[2] !== $ids[0], 'another message on the same line gets its own id');
        $text = '';
        foreach (error_handler_log_files($doc) as $file) {
            $text .= (string) file_get_contents($file);
        }
        TestAssert::same(2, substr_count($text, "\n"), 'one line for each distinct error');
        TestAssert::true(strpos($text, $ids[0]) !== false && strpos($text, $ids[2]) !== false, 'shown ids are in the log');
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== missing log class still shows an id and uses error_log ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('no_log_class', $doc, false, false, '1');
        error_handler_assert_hidden($result['stdout'], $result['stderr'], $doc, 'no_log_class');
        $id = error_handler_id($result['stdout']);
        TestAssert::true($id !== '', 'no_log_class shows id');
        $phpText = is_file($doc . '/php_error.log') ? (string) file_get_contents($doc . '/php_error.log') : '';
        TestAssert::true($id !== '' && strpos($phpText, $id) !== false, 'no_log_class error_log keeps id');
        TestAssert::contains($phpText, 'probe no log class', 'no_log_class error_log keeps detail');
        TestAssert::true(preg_match('/^\[PbootCMS\]/m', $phpText) === 0, 'no_log_class message cannot forge a log line');
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== timeout while holding the log lock does not wait for itself ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('timeout_locked', $doc, true, false, '1');
        TestAssert::contains($result['stdout'], 'LOCK_HELD', 'timeout_locked times out inside the lock');
        TestAssert::true(strpos($result['stdout'], 'LOCK_BLOCKED') === false, 'timeout_locked does not lock the log twice');
        $id = error_handler_id($result['stdout']);
        TestAssert::true($id !== '', 'timeout_locked shows id');
        $phpText = is_file($doc . '/php_error.log') ? (string) file_get_contents($doc . '/php_error.log') : '';
        $row = error_handler_log_row($phpText, $id !== '' ? $id : 'missing id');
        TestAssert::true(is_array($row) && strpos(implode("\t", $row), 'Maximum execution time') !== false, 'timeout_locked error_log keeps id and detail');
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== deep non-fatal error keeps 10 frames without copying the whole stack ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('deep_warning', $doc, true, false, '1');
        $bytes = preg_match('/TRACE_BYTES=(\d+)/', $result['stdout'], $m) ? (int) $m[1] : -1;
        TestAssert::true($bytes >= 0 && $bytes < 2 * 1024 * 1024, 'deep_warning trace memory is bounded: ' . $bytes);
        $files = error_handler_log_files($doc);
        TestAssert::same(1, count($files), 'deep_warning one log file');
        $cols = count($files) === 1 ? explode("\t", trim((string) file_get_contents($files[0]))) : array();
        $frames = isset($cols[5]) ? explode(' | ', $cols[5]) : array();
        TestAssert::same(10, count($frames), 'deep_warning trace has 10 frames');
        TestAssert::true(isset($frames[0]) && strpos($frames[0], 'trigger_error()') !== false, 'deep_warning trace starts at the caller');
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== first error raised while compiling loads the log class ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('compile_deprecated', $doc, true, false, '1');
        TestAssert::contains($result['stdout'], 'COMPILED', 'compile deprecated continues');
        $files = error_handler_log_files($doc);
        if (PHP_VERSION_ID >= 80400) {
            TestAssert::same(1, count($files), 'compile deprecated one log file');
            TestAssert::true(count($files) === 1 && strpos((string) file_get_contents($files[0]), "\tDEPRECATED\t") !== false, 'compile deprecated logged');
        } else {
            TestAssert::same(0, count($files), 'no compile deprecated before PHP 8.4');
        }
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== class_exists miss continues, OSS skip remains ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('class_missing', $doc, false, false, '1');
        TestAssert::same(0, $result['exit_code'], 'class_missing exit 0');
        TestAssert::contains($result['stdout'], 'CLASS_EXISTS=0', 'missing class is false');
        TestAssert::contains($result['stdout'], 'OSS=0', 'OSS autoload skip returns false');
        TestAssert::contains($result['stdout'], 'CONTINUED', 'request continues');
        TestAssert::true(strpos($result['stdout'], '系统运行错误') === false, 'class_missing does not error');
        TestAssert::same(0, count(error_handler_log_files($doc)), 'class_missing writes no error log');
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== debug non-fatal errors log once and keep JSON ===\n";
    $doc = error_handler_temp_dir();
    try {
        $result = error_handler_run_probe('debug_deprecated', $doc, true, true, '1');
        $body = preg_replace('/\nHTTP_STATUS=\d+\s*$/', '', $result['stdout']);
        $body = is_string($body) ? trim($body) : '';
        $json = json_decode($body, true);
        TestAssert::true(is_array($json), 'debug deprecated returns json');
        TestAssert::same(1, isset($json['code']) ? (int) $json['code'] : -1, 'debug deprecated json code 1');
        TestAssert::true(strpos($result['stdout'], 'probe user deprecated') === false, 'stdout hides user deprecated');
        TestAssert::true(strpos($result['stderr'], 'probe user deprecated') === false, 'stderr hides user deprecated');
        TestAssert::true(stripos($result['stdout'] . $result['stderr'], 'Deprecated:') === false, 'response hides engine deprecated text');
        $files = error_handler_log_files($doc);
        TestAssert::same(1, count($files), 'debug deprecated one log file');
        $text = count($files) === 1 ? (string) file_get_contents($files[0]) : '';
        TestAssert::same(1, substr_count($text, 'probe user deprecated'), 'user deprecated logged once');
        TestAssert::same(1, substr_count($text, 'probe user warning'), 'user warning logged once');
        TestAssert::same(1, substr_count($text, 'probe user notice'), 'user notice logged once');
        TestAssert::true(strpos($text, "\tUSER_DEPRECATED\t") !== false, 'user deprecated level');
        TestAssert::true(strpos($text, "\tUSER_WARNING\t") !== false, 'user warning level');
        TestAssert::true(strpos($text, "\tUSER_NOTICE\t") !== false, 'user notice level');
        if (PHP_VERSION_ID >= 80400) {
            TestAssert::true(strpos($text, "\tDEPRECATED\t") !== false, 'engine deprecated logged');
        } else {
            echo "SKIP: engine E_DEPRECATED fixture is PHP 8.4+\n";
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($text));
        if (is_array($lines)) {
            foreach ($lines as $line) {
                if ($line === '') {
                    continue;
                }
                TestAssert::same(6, count(explode("\t", $line)), 'non-fatal log has 6 columns');
            }
        }
    } finally {
        error_handler_rmdir($doc);
    }

    echo "=== debug page escapes exception html and logs the id ===\n";
    foreach (array(false, true) as $ajax) {
        $label = $ajax ? 'debug escape ajax' : 'debug escape html';
        echo "=== $label ===\n";
        $doc = error_handler_temp_dir();
        try {
            $result = error_handler_run_probe('debug_escape', $doc, true, $ajax, '1');
            $stdout = $result['stdout'];
            TestAssert::true(strpos($stdout, '&lt;script&gt;') !== false, $label . ' escapes script');
            TestAssert::true(strpos($stdout, '<script') === false, $label . ' has no raw script tag');
            $id = error_handler_id($stdout);
            TestAssert::true($id !== '', $label . ' shows id');
            if ($ajax) {
                $json = error_handler_json($stdout);
                TestAssert::true(is_array($json), $label . ' json');
                TestAssert::same(0, isset($json['code']) ? (int) $json['code'] : -1, $label . ' json code 0');
            } else {
                TestAssert::contains($stdout, '<h3>EXCEPTION:</h3>', $label . ' shows level');
            }
            $files = error_handler_log_files($doc);
            TestAssert::same(1, count($files), $label . ' one log file');
            if (count($files) === 1 && $id !== '') {
                $row = error_handler_log_row((string) file_get_contents($files[0]), $id);
                TestAssert::true(is_array($row), $label . ' log row');
                if (is_array($row)) {
                    error_handler_assert_row($row, $id, 'EXCEPTION', $files[0], $label);
                    TestAssert::contains($row[4], '<script>alert(1)</script>', $label . ' log keeps raw message');
                }
            }
        } finally {
            error_handler_rmdir($doc);
        }
    }
});
