<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 数据库结构版本（#416）入口约束：一键执行只接受超级管理员 POST 且经 formcheck，账本键不能经配置表单写入，
 * 升级列表中的数据库脚本不可取消勾选。
 *
 * @preserveGlobalState disabled
 */
final class SchemaEntryContractTest extends TestCase
{
    public function testOneClickRunRequiresPostSuperAdminAndFormcheck(): void
    {
        $database = $this->body('apps/admin/controller/system/DatabaseController.php', 'schema');
        $this->assertStringContainsString("if (! \$_POST || session('ucode') != '10001')", $database);
        $this->assertStringContainsString('$schema->run()', $database);
        $this->assertStringContainsString("purge_runtime_cache(RUN_PATH, 'config')", $database);

        $admin = $this->source('apps/common/AdminController.php');
        $this->assertSame(1, preg_match('/\$nocheck = array\((.*?)\);/s', $admin, $m));
        $this->assertStringNotContainsString("'Database'", $m[1], 'Database 控制器不得免检 formcheck');
        $this->assertStringNotContainsString('function schema(', $this->source('apps/admin/controller/system/UpgradeController.php'), 'Upgrade 控制器免检 formcheck，不放执行入口');

        $home = $this->body('apps/admin/controller/IndexController.php', 'home');
        $this->assertStringContainsString("if (session('ucode') == '10001')", $home);
        $tpl = $this->source('apps/admin/view/default/system/home.html');
        $this->assertStringContainsString('<form method="post" action="{url./admin/Database/schema}"', $tpl);
        $this->assertStringContainsString('<input type="hidden" name="formcheck" value="{$formcheck}">', $tpl);
    }

    public function testLedgerKeyCannotBeWrittenFromConfigForm(): void
    {
        $body = $this->body('apps/admin/controller/system/ConfigController.php', 'modDbConfig');
        $guard = strpos($body, "if (\$key == 'schema_version') {");
        $this->assertNotFalse($guard);
        $this->assertLessThan(strpos($body, '$value = post($key);'), $guard, '读取提交值之前就拒绝');
    }

    public function testSqlRowsCannotBeUnchecked(): void
    {
        $tpl = $this->source('apps/admin/view/default/system/upgrade.html');
        $this->assertStringContainsString('{if($value->sql)}disabled', $tpl, '稍后更新列表');
        $this->assertStringContainsString("(data[i].sql ? ' disabled", $tpl, '检查更新列表');
        $this->assertStringContainsString('$(".checkitem:enabled").prop("checked", false);', $tpl, '全选框取消时保留数据库脚本');
        $this->assertStringNotContainsString('$(".checkitem").prop("checked", false);', $tpl);
    }

    public function testPdoCommitChecksActiveTransaction(): void
    {
        $body = $this->body('core/database/Pdo.php', 'commitTransaction');
        $this->assertStringContainsString('$this->master->inTransaction() ? $this->master->commit() : true', $body);
    }

    private function source(string $rel): string
    {
        $src = file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $this->assertIsString($src, $rel);
        return $src;
    }

    private function body(string $rel, string $method): string
    {
        $src = $this->source($rel);
        $pos = strpos($src, 'function ' . $method . '(');
        $this->assertNotFalse($pos, $rel . '::' . $method);
        $next = strpos($src, "\n    // ", $pos + 1);
        $nextFn = strpos($src, 'function ', $pos + 1);
        $end = $nextFn === false ? strlen($src) : $nextFn;
        if ($next !== false && $next < $end) {
            $end = $next;
        }
        return substr($src, $pos, $end - $pos);
    }
}
