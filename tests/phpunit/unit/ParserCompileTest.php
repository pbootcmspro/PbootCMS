<?php

declare(strict_types=1);

use core\view\Parser;
use PHPUnit\Framework\TestCase;

/**
 * Parser::compile 编译对照。成功结果逐字节比较；parNote 的换行跟随 Parser.php，比较前把 CRLF 折成 LF。
 * 非法 {if()} 只比较字符串，不 include、不 eval。{pboot:if} 的运行时断言在 tests/unit/ValidateIfConditionTest.php。
 * 静态 $tplInc 当前不重置。E7 ② 在 compile 内清空后，翻转 testTplIncIsNotResetBetweenCompiles 的第二次尾记。
 *
 * @covers \core\view\Parser
 * @preserveGlobalState disabled
 */
final class ParserCompileTest extends TestCase
{
    /** @var array<int, string> */
    private $dirs = array();

    protected function setUp(): void
    {
        if (!defined('TEST_ROOT')) {
            require dirname(__DIR__, 2) . '/bootstrap.php';
        }
        require_once CORE_PATH . '/view/Parser.php';
        $property = new ReflectionProperty(Parser::class, 'tplInc');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue(null, array());
        $this->dirs = array();
    }

    protected function tearDown(): void
    {
        foreach ($this->dirs as $dir) {
            $this->removeTree($dir);
        }
    }

    public static function compileCases(): array
    {
        $cases = require dirname(__DIR__, 2) . '/fixtures/parser/cases.php';
        $sets = array();
        foreach ($cases as $name => $case) {
            $sets[$name] = array($case);
        }
        return $sets;
    }

    /**
     * @dataProvider compileCases
     * @param array<string, mixed> $case
     */
    public function testCompile(array $case): void
    {
        ConfigStub::set($case['config'] ?? array());
        $dir = $this->makeDir();
        if (isset($case['files'])) {
            foreach ($case['files'] as $name => $content) {
                $this->write($dir, $name, $content);
            }
            $entry = $dir . '/' . $case['entry'];
            $incs = array();
            foreach ($case['incs'] as $rel) {
                $incs[] = $dir . '/' . $rel;
            }
        } else {
            $this->write($dir, 'main.html', $case['source']);
            $entry = $dir . '/main.html';
            $incs = array();
        }

        $actual = $this->compile($dir, $entry, $case['module'] ?? 'admin');
        $expected = $case['expected'] . $this->footer($incs);
        if (!empty($case['normalize_newlines'])) {
            $actual = str_replace("\r\n", "\n", $actual);
            $expected = str_replace("\r\n", "\n", $expected);
        }
        $this->assertSame($expected, $actual);
    }

    public function testCompileStripsUtf8Bom(): void
    {
        $dir = $this->makeDir();
        $this->write($dir, 'main.html', "\xEF\xBB\xBF" . '{$name}');
        $actual = $this->compile($dir, $dir . '/main.html');
        $this->assertSame('<?php echo $this->getVar(\'name\');?>' . $this->footer(array()), $actual);
    }

    public function testIncludeCount49Succeeds(): void
    {
        $dir = $this->makeDir();
        $lines = array();
        $incs = array();
        for ($i = 0; $i < 49; $i++) {
            $name = 'i' . $i . '.html';
            $this->write($dir, $name, 'x');
            $lines[] = '{include file=' . $name . '}';
            $incs[] = $dir . '/' . $name;
        }
        $this->write($dir, 'main.html', implode('', $lines));
        $actual = $this->compile($dir, $dir . '/main.html');
        $this->assertSame(str_repeat('x', 49) . $this->footer($incs), $actual);
    }

    public function testTplIncIsNotResetBetweenCompiles(): void
    {
        $dir = $this->makeDir();
        $this->write($dir, 'part.html', 'PART');
        $this->write($dir, 'with.html', '{include file=part.html}');
        $this->write($dir, 'plain.html', 'hello');
        $inc = $dir . '/part.html';

        $first = $this->compile($dir, $dir . '/with.html');
        $second = $this->compile($dir, $dir . '/plain.html');

        $this->assertSame('PART' . $this->footer(array($inc)), $first);
        $this->assertSame('hello' . $this->footer(array($inc)), $second);
    }

    public static function illegalIfSources(): array
    {
        return array(
            'system' => array("{if(system('id'))}x{/if}"),
            'backtick' => array('{if(`id`)}x{/if}'),
            'file_get_contents' => array("{if(file_get_contents('a'))}x{/if}"),
        );
    }

    /**
     * 恶意条件只作模板数据。不断言控制器层 validateIfCondition，也不执行编译结果。
     *
     * @dataProvider illegalIfSources
     */
    public function testIllegalIfStaysUncompiled(string $source): void
    {
        $dir = $this->makeDir();
        $this->write($dir, 'main.html', $source);
        $actual = $this->compile($dir, $dir . '/main.html');
        $this->assertSame($source . $this->footer(array()), $actual);
        $this->assertStringNotContainsString('<?php if', $actual);
    }

    public function testDefaultTemplateExcerptsRemain(): void
    {
        $foot = file_get_contents(ROOT_PATH . 'template/default/html/comm/foot.html');
        $index = file_get_contents(ROOT_PATH . 'template/default/html/index.html');
        $this->assertIsString($foot);
        $this->assertIsString($index);
        $this->assertStringContainsString('{pboot:qrcode string={pboot:httpurl}{URL}}', $foot);
        $this->assertStringContainsString('{include file=comm/head.html}', $index);
        $this->assertStringContainsString("{pboot:if('[slide:link]' != '')}", $index);
    }

    public function testTemplateReadErrorExitsInChild(): void
    {
        $this->assertProbeMessage('missing-template', '模板文件读取错误！');
    }

    public function testMissingIncludeExitsInChild(): void
    {
        $this->assertProbeMessage('missing-include', '包含文件不存在！');
    }

    public function testIncludeLimitExitsInChild(): void
    {
        $this->assertProbeMessage('over-limit', '检测到您模板中包含文件超过50个');
    }

    public function testEmptyIncludeReadErrorExitsInChild(): void
    {
        $this->assertProbeMessage('empty-include', '包含的模板文件empty.html读取错误！');
    }

    /**
     * M 决定包含文件按后台还是前台规则查找；每个用例独立进程，可以各自定义
     */
    private function compile(string $dir, string $file, string $module = 'admin'): string
    {
        if (!defined('M')) {
            define('M', $module);
        }
        $this->assertSame($module, M);
        return Parser::compile($dir, $file);
    }

    /**
     * @param array<int, string> $paths
     */
    private function footer(array $paths): string
    {
        return '<?php return ' . var_export(array_unique($paths), true) . '; ?>';
    }

    private function assertProbeMessage(string $mode, string $needle): void
    {
        $dir = $this->makeDir();
        list($code, $stdout, $stderr) = $this->runProbe($mode, $dir);
        $this->assertStringContainsString($needle, $stdout, 'exit ' . $code . "\n" . $stderr);
        $this->assertStringNotContainsString('NO_ERROR', $stdout);
    }

    /**
     * @return array{0:int,1:string,2:string}
     */
    private function runProbe(string $mode, string $dir): array
    {
        $phpBin = (defined('PHP_BINARY') && PHP_BINARY !== '') ? PHP_BINARY : 'php';
        $script = dirname(__DIR__, 2) . '/scripts/parser_compile_error_probe.php';
        $pipes = array();
        $proc = proc_open(
            array($phpBin, $script, $mode, $dir),
            array(
                0 => array('pipe', 'r'),
                1 => array('pipe', 'w'),
                2 => array('pipe', 'w'),
            ),
            $pipes
        );
        if (!is_resource($proc)) {
            $this->fail('proc_open failed');
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $exitCode = 1;
        $deadline = microtime(true) + 15;
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            $state = proc_get_status($proc);
            if (!$state['running']) {
                $exitCode = (int) $state['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                proc_terminate($proc);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
                $this->fail("probe timed out\n" . $stdout . "\n" . $stderr);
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

    private function makeDir(): string
    {
        $dir = rtrim(sys_get_temp_dir(), '\\/') . '/pboot-parser-' . getmypid() . '-' . str_replace('.', '', uniqid('', true));
        if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
            $this->fail('cannot create temp dir');
        }
        $this->dirs[] = $dir;
        return $dir;
    }

    private function write(string $dir, string $name, string $content): void
    {
        $path = $dir . '/' . $name;
        $parent = dirname($path);
        if (!is_dir($parent) && !mkdir($parent, 0777, true) && !is_dir($parent)) {
            $this->fail('cannot create ' . $parent);
        }
        if (file_put_contents($path, $content) === false) {
            $this->fail('cannot write ' . $path);
        }
    }

    private function removeTree(string $dir): void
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
                $this->removeTree($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
