<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * purge_runtime_cache 模式表（#405）：config 只清配置缓存；all/sys/未知模式与 delall 行为不变；
 * 任何常规模式都不删除 image、session、data、archive；config 模式另外不删除 upgrade、complile、cache。
 *
 * @preserveGlobalState disabled
 */
final class PurgeRuntimeCacheModeTest extends TestCase
{
    private const DIRS = array('cache', 'complile', 'config', 'upgrade', 'image', 'session', 'data', 'archive');

    private $run;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        require_once CORE_PATH . '/function/file.php';
        $this->run = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot_purge_mode_' . uniqid('', true);
    }

    protected function tearDown(): void
    {
        path_delete($this->run, true);
    }

    public function testConfigModeClearsOnlyConfig(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'config'));
        $this->assertFileDoesNotExist($probes['config']);
        foreach (array('cache', 'complile', 'upgrade', 'image', 'session', 'data', 'archive') as $dir) {
            $this->assertFileExists($probes[$dir], 'config mode keeps ' . $dir);
        }
    }

    public function testConfigModeKeepsDirectoriesAndUpgradeStaging(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'config'));
        $this->assertDirectoryExists($this->run . '/config');
        $this->assertDirectoryExists($this->run . '/upgrade');
        $this->assertFileExists($probes['upgrade']);
    }

    public function testAllModeClearsCacheComplileConfigUpgradeOnly(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'all'));
        foreach (array('cache', 'complile', 'config', 'upgrade') as $dir) {
            $this->assertFileDoesNotExist($probes[$dir], 'all mode clears ' . $dir);
        }
        foreach (array('image', 'session', 'data', 'archive') as $dir) {
            $this->assertFileExists($probes[$dir], 'all mode keeps ' . $dir);
        }
    }

    public function testSysModeKeepsCache(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'sys'));
        foreach (array('complile', 'config', 'upgrade') as $dir) {
            $this->assertFileDoesNotExist($probes[$dir], 'sys mode clears ' . $dir);
        }
        foreach (array('cache', 'image', 'session', 'data', 'archive') as $dir) {
            $this->assertFileExists($probes[$dir], 'sys mode keeps ' . $dir);
        }
    }

    public function testCacheModeClearsOnlyPageCache(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'cache'));
        $this->assertFileDoesNotExist($probes['cache']);
        $this->assertDirectoryExists($this->run . '/cache');
        foreach (array('complile', 'config', 'upgrade', 'image', 'session', 'data', 'archive') as $dir) {
            $this->assertFileExists($probes[$dir], 'cache mode keeps ' . $dir);
        }
    }

    public function testUnknownModeFallsBackToSys(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'no-such-mode'));
        foreach (array('complile', 'config', 'upgrade') as $dir) {
            $this->assertFileDoesNotExist($probes[$dir], 'unknown mode clears ' . $dir);
        }
        foreach (array('cache', 'image', 'session', 'data', 'archive') as $dir) {
            $this->assertFileExists($probes[$dir], 'unknown mode keeps ' . $dir);
        }
    }

    public function testDelallWipesEverythingIncludingImage(): void
    {
        $probes = $this->seed();
        $this->assertTrue(purge_runtime_cache($this->run, 'config', true));
        foreach (self::DIRS as $dir) {
            $this->assertFileDoesNotExist($probes[$dir], 'delall removes ' . $dir);
        }
    }

    public function testMissingRunPathReturnsTrue(): void
    {
        $this->assertTrue(purge_runtime_cache($this->run . '/missing', 'config'));
    }

    /**
     * @return array<string, string> 目录名 => 探针文件路径
     */
    private function seed(): array
    {
        $probes = array();
        foreach (self::DIRS as $dir) {
            $path = $this->run . '/' . $dir;
            if (! is_dir($path)) {
                mkdir($path, 0777, true);
            }
            $file = $path . '/probe_' . $dir . '.txt';
            file_put_contents($file, $dir);
            $probes[$dir] = $file;
        }
        return $probes;
    }
}
