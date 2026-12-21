<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers tests/phpunit/ScriptTestCase.php
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

$runnerExitStatusPhpunit = ROOT_PATH . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phpunit';
if (!is_file($runnerExitStatusPhpunit)) {
    echo "SKIP: vendor/bin/phpunit unavailable\n";
    return 0;
}

function runner_exit_status_rmtree($dir)
{
    if (!is_dir($dir)) {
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
            runner_exit_status_rmtree($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function runner_exit_status_capture($command, $cwd)
{
    $pipes = array();
    $proc = proc_open(
        $command,
        array(
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('pipe', 'w'),
        ),
        $pipes,
        $cwd
    );
    if (!is_resource($proc)) {
        return array(1, 'proc_open failed');
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = '';
    $stderr = '';
    $code = 1;
    while (true) {
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        $state = proc_get_status($proc);
        if (!$state['running']) {
            $code = (int) $state['exitcode'];
            break;
        }
        usleep(10000);
    }
    $stdout .= (string) stream_get_contents($pipes[1]);
    $stderr .= (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return array($code, $stdout . $stderr);
}

return TestAssert::runSuite(function () use ($runnerExitStatusPhpunit) {
    echo "=== PHPUnit 脚本适配器退出码 ===\n";

    $phpBin = PHP_BINARY !== '' ? PHP_BINARY : 'php';
    $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot_exit_status_' . getmypid();
    $scripts = $base . DIRECTORY_SEPARATOR . 'scripts';
    $classFile = $base . DIRECTORY_SEPARATOR . 'ExitStatusProbeScriptsTest.php';
    $configFile = $base . DIRECTORY_SEPARATOR . 'phpunit.xml';
    $scriptFile = $scripts . DIRECTORY_SEPARATOR . 'ProbeScriptTest.php';
    $bootstrap = ROOT_PATH . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    $scriptCase = TEST_ROOT . 'phpunit' . DIRECTORY_SEPARATOR . 'ScriptTestCase.php';

    runner_exit_status_rmtree($base);
    TestAssert::true(mkdir($scripts, 0777, true) || is_dir($scripts), '临时套件目录已创建');

    $runCase = function ($script, $isolate) use (
        $phpBin,
        $runnerExitStatusPhpunit,
        $scripts,
        $classFile,
        $configFile,
        $scriptFile,
        $bootstrap,
        $scriptCase
    ) {
        file_put_contents($scriptFile, $script);
        $doc = $isolate
            ? "/**\n * @runTestsInSeparateProcesses\n * @preserveGlobalState disabled\n */\n"
            : '';
        $class = "<?php\n"
            . "declare(strict_types=1);\n"
            . 'require_once ' . var_export($scriptCase, true) . ";\n"
            . $doc
            . "final class ExitStatusProbeScriptsTest extends ScriptTestCase\n"
            . "{\n"
            . "    protected static function suiteDir(): string\n"
            . "    {\n"
            . '        return ' . var_export($scripts, true) . ";\n"
            . "    }\n"
            . "}\n";
        file_put_contents($classFile, $class);
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . '<phpunit bootstrap="' . str_replace('\\', '/', $bootstrap) . '"'
            . ' cacheResult="false"'
            . ' processIsolation="' . ($isolate ? 'true' : 'false') . '"'
            . " beStrictAboutOutputDuringTests=\"true\">\n"
            . '  <testsuites><testsuite name="probe"><file>'
            . str_replace('\\', '/', $classFile)
            . "</file></testsuite></testsuites>\n"
            . "  <php><ini name=\"display_errors\" value=\"stdout\"/></php>\n"
            . "</phpunit>\n";
        file_put_contents($configFile, $xml);
        return runner_exit_status_capture(array(
            $phpBin,
            $runnerExitStatusPhpunit,
            '-c',
            $configFile,
            '--do-not-cache-result',
            '--colors=never',
        ), ROOT_PATH);
    };

    try {
        list($passedCode, $passedOutput) = $runCase("<?php\nreturn 0;\n", true);
        TestAssert::same(0, $passedCode, '顶层 return 0 使 PHPUnit 成功');
        TestAssert::contains($passedOutput, 'Tests: 1', '顶层 return 0 执行了一个用例');
        TestAssert::notContains($passedOutput, 'FAILURES!', '顶层 return 0 没有失败');

        list($failedCode, $failedOutput) = $runCase("<?php\nreturn 1;\n", true);
        TestAssert::true($failedCode !== 0, '顶层 return 1 使 PHPUnit 失败');
        TestAssert::contains($failedOutput, 'FAILURES!', '顶层 return 1 被识别为失败');

        list($failLineCode, $failLineOutput) = $runCase("<?php\necho \"FAIL: boom\\n\";\nreturn 0;\n", true);
        TestAssert::true($failLineCode !== 0, '打印 FAIL 后 return 0 仍然失败');
        TestAssert::contains($failLineOutput, 'FAILURES!', 'FAIL 行被识别为失败');

        list($skipCode, $skipOutput) = $runCase("<?php\necho \"SKIP: no database\\n\";\nreturn 0;\n", true);
        TestAssert::same(0, $skipCode, '只有 SKIP 时 PHPUnit 成功退出');
        TestAssert::contains($skipOutput, 'Skipped:', '只有 SKIP 的脚本被记为 skipped');

        list($mixedCode, $mixedOutput) = $runCase("<?php\necho \"OK: sqlite\\nSKIP: no mysql\\n\";\nreturn 0;\n", true);
        TestAssert::same(0, $mixedCode, '部分 SKIP 时 PHPUnit 成功退出');
        TestAssert::contains($mixedOutput, 'SKIP: no mysql', '部分 SKIP 的原因会显示');
        TestAssert::contains($mixedOutput, 'Assertions: 1', '部分 SKIP 保留通过的断言数');

        list($openCode, $openOutput) = $runCase("<?php\necho \"SHOULD NOT RUN\\n\";\nreturn 0;\n", false);
        TestAssert::true($openCode !== 0, '关闭进程隔离时适配器失败');
        TestAssert::contains($openOutput, 'must run in separate processes', '非隔离运行被拒绝');
        TestAssert::notContains($openOutput, 'SHOULD NOT RUN', '非隔离运行不会执行脚本');
    } finally {
        runner_exit_status_rmtree($base);
    }
});
