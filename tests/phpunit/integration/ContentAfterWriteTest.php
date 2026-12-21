<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 内容写入后统一清理页面缓存（#427）：只清 runtime/cache，保留 runtime 下其他目录。
 *
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @preserveGlobalState disabled
 */
final class ContentAfterWriteTest extends TestCase
{
    private $base = '';

    private $run = '';

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        require_once CORE_PATH . '/function/file.php';
        require_once APP_PATH . '/common/function.php';
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot_content_after_write_' . uniqid('', true);
        $this->run = $this->base . DIRECTORY_SEPARATOR . 'runtime';
        mkdir($this->run, 0777, true);
        define('RUN_PATH', $this->run);
    }

    protected function tearDown(): void
    {
        path_delete($this->base, true);
    }

    public function testOnlyPageCacheIsCleared(): void
    {
        $probes = $this->seed();
        content_after_write('mod', array(1));
        $this->assertFileDoesNotExist($probes['cache']);
        $this->assertDirectoryExists($this->run . '/cache');
        foreach (array('complile', 'config', 'upgrade', 'image', 'session', 'data', 'archive') as $dir) {
            $this->assertFileExists($probes[$dir], 'keeps ' . $dir);
        }
    }

    /** @return array<string, string> */
    private function seed(): array
    {
        $probes = array();
        foreach (array('cache', 'complile', 'config', 'upgrade', 'image', 'session', 'data', 'archive') as $dir) {
            $path = $this->run . '/' . $dir;
            mkdir($path, 0777, true);
            $file = $path . '/probe_' . $dir . '.txt';
            file_put_contents($file, $dir);
            $probes[$dir] = $file;
        }
        return $probes;
    }
}
