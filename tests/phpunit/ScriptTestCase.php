<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 每个原有 *Test.php 都在独立 PHP 进程中执行，父进程只收集路径。
 *
 * 子进程的顶层 return 作为退出码，标准输出原样保留。
 * 不在本进程 include 脚本，避免输出缓冲、自动加载和常量被外层运行器改变。
 */
abstract class ScriptTestCase extends TestCase
{
    abstract protected static function suiteDir(): string;

    public static function scripts(): array
    {
        $files = glob(static::suiteDir() . DIRECTORY_SEPARATOR . '*Test.php');
        if ($files === false) {
            return array();
        }
        sort($files);
        $sets = array();
        foreach ($files as $file) {
            $sets[basename($file, '.php')] = array($file);
        }
        return $sets;
    }

    /**
     * @dataProvider scripts
     */
    public function testScript(string $file)
    {
        if (!$this->isInIsolation()) {
            $this->fail('test scripts must run in separate processes');
        }

        list($status, $output, $stderr) = self::runScript($file);
        list($ok, $failLines, $skip) = self::classify($output);

        $outcome = 'passed';
        if ($status !== 0 || $failLines > 0) {
            $outcome = 'failed';
        } elseif ($ok === 0 && $skip !== array()) {
            $outcome = 'skipped';
        }

        if ($outcome === 'failed') {
            $message = 'script status ' . $status . ', FAIL ' . $failLines . "\n" . $output;
            if ($stderr !== '') {
                $message .= "\n---- stderr ----\n" . $stderr;
            }
            $this->fail($message);
        }
        if ($outcome === 'skipped') {
            $this->markTestSkipped(implode("\n", $skip));
        }
        if ($ok > 0) {
            $this->addToAssertionCount($ok);
        }
        if ($skip !== array()) {
            // 部分跳过仍算通过，用警告列出原因，避免误以为全部执行过
            $this->addWarning(implode("\n", $skip));
        }
    }

    private static function runScript(string $file): array
    {
        $phpBin = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
        $runner = '$_testStatus = require $argv[1]; exit(is_int($_testStatus) ? $_testStatus : 0);';
        $pipes = array();
        $proc = proc_open(
            array($phpBin, '-r', $runner, $file),
            array(
                0 => array('pipe', 'r'),
                1 => array('pipe', 'w'),
                2 => array('pipe', 'w'),
            ),
            $pipes,
            dirname(__DIR__, 2)
        );
        if (!is_resource($proc)) {
            return array(1, '', 'proc_open failed');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $exitCode = 1;
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $state = proc_get_status($proc);
            if (!$state['running']) {
                $exitCode = (int) $state['exitcode'];
                break;
            }
            usleep(10000);
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);

        return array($exitCode, $stdout, $stderr);
    }

    private static function classify(string $output): array
    {
        $ok = 0;
        $failLines = 0;
        $skip = array();
        foreach (preg_split("/\r\n|\n|\r/", $output) as $line) {
            if (strncmp($line, 'OK:', 3) === 0) {
                $ok++;
            } elseif (strncmp($line, 'FAIL:', 5) === 0) {
                $failLines++;
            } elseif (strncmp($line, 'SKIP:', 5) === 0) {
                $skip[] = $line;
            }
        }
        return array($ok, $failLines, $skip);
    }
}
