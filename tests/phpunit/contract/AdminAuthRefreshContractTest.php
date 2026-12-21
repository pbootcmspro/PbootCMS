<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 后台权限会话只在 admin_set_auth 写入；AdminController 在 checkLevel 前刷新（#420）。
 *
 * @coversNothing
 * @preserveGlobalState disabled
 */
final class AdminAuthRefreshContractTest extends TestCase
{
    private const AUTH_KEYS = 'acodes|acode|rcodes|levels|menu_tree|area_map|area_tree';

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
    }

    public function testAdminControllerRefreshesBeforeCheckLevel(): void
    {
        $src = file_get_contents(APP_PATH . '/common/AdminController.php');
        $this->assertNotFalse($src);
        $this->assertMatchesRegularExpression(
            '/function\s+__construct\s*\(\s*\)\s*\{.*?\$this->refreshAuth\s*\(\s*\)\s*;.*?\$this->checkLevel\s*\(\s*\)\s*;/s',
            $src,
            'refreshAuth must run before checkLevel'
        );
        $this->assertStringContainsString('private function refreshAuth()', $src);
        $this->assertStringContainsString("getUserAuth(session('ucode'))", $src);
        $this->assertStringContainsString('admin_set_auth($auth)', $src);
        $this->assertStringContainsString("您账号的区域权限设置有误", $src);
        $this->assertStringContainsString('您的账号已被禁用或删除，请联系管理员！', $src);
    }

    public function testAuthSessionWritesOnlyInAdminSetAuthAndAreaSwitch(): void
    {
        $sessionWrite = "/session\\s*\\(\\s*['\"](" . self::AUTH_KEYS . ")['\"]\\s*,/";
        $superglobalWrite = "/\\\$_SESSION\\s*\\[\\s*['\"](" . self::AUTH_KEYS . ")['\"]\\s*\\]\\s*=/";

        $allowed = array(
            $this->norm(APP_PATH . '/common/function.php'),
            $this->norm(APP_PATH . '/admin/controller/IndexController.php'),
        );
        $hits = array();
        foreach ($this->phpFiles(APP_PATH) as $file) {
            $code = file_get_contents($file);
            if ($code === false) {
                continue;
            }
            if (! preg_match_all($sessionWrite, $code, $m1, PREG_OFFSET_CAPTURE)
                && ! preg_match_all($superglobalWrite, $code, $m2, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $norm = $this->norm($file);
            if (! in_array($norm, $allowed, true)) {
                $hits[] = $norm;
                continue;
            }
            if (strpos($norm, 'function.php') !== false) {
                $this->assertAuthWritesInsideAdminSetAuth($code);
            }
            if (strpos($norm, 'IndexController.php') !== false) {
                $this->assertIndexControllerOnlyWritesAcodeInArea($code, $sessionWrite);
            }
        }
        $this->assertSame(array(), $hits, 'unexpected auth session writers: ' . implode(', ', $hits));
    }

    public function testPatchesRemovedAndAddFormMenuIndependentOfSessionTree(): void
    {
        $form = file_get_contents(APP_PATH . '/admin/model/content/FormModel.php');
        $this->assertNotFalse($form);
        $this->assertStringNotContainsString("session('menu_tree')", $form);
        $this->assertDoesNotMatchRegularExpression(
            '/function\s+addFormMenu\s*\([^)]*\)\s*\{[^}]*mcode\s*==\s*[\'"]M157[\'"]/s',
            $form,
            'addFormMenu must not gate insert on session M157'
        );
        $this->assertMatchesRegularExpression(
            '/function\s+addFormMenu\s*\([^)]*\)\s*\{.*?return\s+parent::table\([\'"]ay_menu[\'"]\)->autoTime\(\)->insert\(\$data\)\s*;/s',
            $form
        );

        $area = file_get_contents(APP_PATH . '/admin/controller/system/AreaController.php');
        $this->assertNotFalse($area);
        $this->assertStringNotContainsString("session('acodes'", $area);
        $this->assertStringNotContainsString("session('area_map'", $area);
        $this->assertStringNotContainsString("session('area_tree'", $area);
        $this->assertStringNotContainsString('session_unset()', $area);
        $this->assertStringNotContainsString('请重新登录', $area);
    }

    public function testLoginWritesAuthViaSharedHelper(): void
    {
        $index = file_get_contents(APP_PATH . '/admin/controller/IndexController.php');
        $this->assertNotFalse($index);
        $this->assertStringContainsString('admin_set_auth($login->auth, true)', $index);
        $this->assertDoesNotMatchRegularExpression(
            "/session\\s*\\(\\s*['\"](acodes|rcodes|levels|menu_tree|area_map|area_tree)['\"]\\s*,/",
            $index
        );

        $model = file_get_contents(APP_PATH . '/admin/model/IndexModel.php');
        $this->assertNotFalse($model);
        $this->assertStringContainsString('function getUserAuth($ucode)', $model);
        $this->assertMatchesRegularExpression(
            '/function\s+login\s*\([^)]*\)\s*\{.*?\$this->getUserAuth\(\$result->ucode\)/s',
            $model
        );
    }

    private function assertAuthWritesInsideAdminSetAuth(string $code): void
    {
        $this->assertMatchesRegularExpression(
            '/function\s+admin_set_auth\s*\(\s*\$auth\s*,\s*\$reset_acode\s*=\s*false\s*\)/',
            $code
        );
        if (! preg_match('/function\s+admin_set_auth\s*\([^)]*\)\s*\{/', $code, $m, PREG_OFFSET_CAPTURE)) {
            $this->fail('admin_set_auth not found');
        }
        $start = $m[0][1];
        $brace = strpos($code, '{', $start);
        $depth = 0;
        $end = $brace;
        $len = strlen($code);
        for ($i = $brace; $i < $len; $i++) {
            $ch = $code[$i];
            if ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    $end = $i;
                    break;
                }
            }
        }
        $body = substr($code, $brace, $end - $brace + 1);
        $outside = substr($code, 0, $start) . substr($code, $end + 1);
        $pattern = "/session\\s*\\(\\s*['\"](" . self::AUTH_KEYS . ")['\"]\\s*,/";
        $this->assertMatchesRegularExpression($pattern, $body);
        $this->assertDoesNotMatchRegularExpression($pattern, $outside);
    }

    private function assertIndexControllerOnlyWritesAcodeInArea(string $code, string $sessionWrite): void
    {
        preg_match_all($sessionWrite, $code, $matches, PREG_OFFSET_CAPTURE);
        $this->assertNotEmpty($matches[0], 'area() should write session acode');
        foreach ($matches[1] as $keyMatch) {
            $this->assertSame('acode', $keyMatch[0], 'IndexController may only write session acode');
        }
        if (! preg_match('/function\s+area\s*\(\s*\)\s*\{(.*?)\n    \}/s', $code, $areaFn)) {
            $this->fail('area() not found');
        }
        $this->assertStringContainsString("session('acode'", $areaFn[1]);
        $outside = preg_replace('/function\s+area\s*\(\s*\)\s*\{.*?\n    \}/s', '', $code, 1);
        $this->assertDoesNotMatchRegularExpression($sessionWrite, $outside);
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        $out = array();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && substr($file->getFilename(), -4) === '.php') {
                $out[] = $file->getPathname();
            }
        }
        return $out;
    }

    private function norm(string $path): string
    {
        return strtolower(str_replace('\\', '/', $path));
    }
}
