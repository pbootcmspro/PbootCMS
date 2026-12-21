<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 运行时缓存清理统一入口（#405）：业务代码不得直接 path_delete(RUN_PATH . '/…')，
 * 只允许会话清理（'/session'）作为登记例外；配置缓存清理统一走 purge_runtime_cache(RUN_PATH, 'config')。
 *
 * @preserveGlobalState disabled
 */
final class RuntimeCachePurgeContractTest extends TestCase
{
    private const DIRECT_DELETE = "/path_delete\\(\\s*RUN_PATH(?!\\s*\\.\\s*(['\"])\\/session\\1)/";

    public function testDetectorFlagsDirectRunPathDeleteButNotSession(): void
    {
        $this->assertSame(1, preg_match_all(self::DIRECT_DELETE, "path_delete(RUN_PATH . '/config');"));
        $this->assertSame(1, preg_match_all(self::DIRECT_DELETE, 'path_delete(RUN_PATH . "/cache", true);'));
        $this->assertSame(1, preg_match_all(self::DIRECT_DELETE, 'path_delete(RUN_PATH);'));
        $this->assertSame(0, preg_match_all(self::DIRECT_DELETE, "path_delete(RUN_PATH . '/session', false, array());"));
        $this->assertSame(0, preg_match_all(self::DIRECT_DELETE, "path_delete(RUN_PATH . '/session',true);"));
        $this->assertSame(1, preg_match_all(self::DIRECT_DELETE, "path_delete(RUN_PATH . '/session_ticket');"));
    }

    public function testNoDirectRunPathDeleteOutsideSessionAndHelper(): void
    {
        $violations = array();
        foreach ($this->phpFiles(array('apps', 'core')) as $rel => $code) {
            if ($rel === 'core/function/file.php') {
                $code = $this->stripPurgeRuntimeCache($code);
            }
            if (preg_match_all(self::DIRECT_DELETE, $code, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as $hit) {
                    $line = substr_count(substr($code, 0, $hit[1]), "\n") + 1;
                    $violations[] = $rel . ':' . $line;
                }
            }
        }
        $this->assertSame(array(), $violations, '业务代码须经 purge_runtime_cache，仅会话清理可直接 path_delete(RUN_PATH)');
    }

    public function testConfigOnlyCallSitesUseHelper(): void
    {
        // 只要求每个文件至少一处，新增合法调用不应让本用例失败；直接删除由全仓扫描用例拦截
        $files = array(
            'apps/admin/controller/system/ConfigController.php',
            'apps/admin/model/system/ConfigModel.php',
            'apps/admin/controller/system/AreaController.php',
            'apps/admin/controller/content/SiteController.php',
            'apps/admin/controller/IndexController.php',
            'core/function/file.php',
            'apps/admin/controller/system/DatabaseController.php',
        );
        $call = "purge_runtime_cache(RUN_PATH, 'config')";
        foreach ($files as $rel) {
            $this->assertGreaterThanOrEqual(1, substr_count($this->read($rel), $call), $rel . ' config purge call');
        }
    }

    public function testUpgradeSuccessPurgesAllOnce(): void
    {
        $code = $this->read('apps/admin/controller/system/UpgradeController.php');
        $this->assertSame(1, substr_count($code, "purge_runtime_cache(RUN_PATH, 'all')"));
        $this->assertStringNotContainsString("path_delete(RUN_PATH . '/upgrade'", $code);
    }

    public function testPurgeHelperBodyHasNoRunPathDelete(): void
    {
        $body = $this->purgeRuntimeCacheBody($this->read('core/function/file.php'));
        $this->assertNotSame('', $body, 'purge_runtime_cache body located');
        $this->assertStringNotContainsString('path_delete(RUN_PATH', $body);
        $this->assertStringNotContainsString("'image'", $body);
    }

    /**
     * @return array<string, string> 相对路径 => 源码
     */
    private function phpFiles(array $roots): array
    {
        $base = dirname(__DIR__, 3);
        $out = array();
        foreach ($roots as $root) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base . '/' . $root, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
                    $out[$rel] = file_get_contents($file->getPathname());
                }
            }
        }
        ksort($out);
        return $out;
    }

    private function read(string $rel): string
    {
        $src = file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $this->assertIsString($src, $rel);
        return $src;
    }

    private function purgeRuntimeCacheBody(string $code): string
    {
        $code = str_replace("\r\n", "\n", $code);
        $pos = strpos($code, 'function purge_runtime_cache(');
        if ($pos === false) {
            return '';
        }
        $end = strpos($code, "\n}\n", $pos);
        return $end === false ? '' : substr($code, $pos, $end + 3 - $pos);
    }

    private function stripPurgeRuntimeCache(string $code): string
    {
        $code = str_replace("\r\n", "\n", $code);
        $body = $this->purgeRuntimeCacheBody($code);
        return $body === '' ? $code : str_replace($body, '', $code);
    }
}
