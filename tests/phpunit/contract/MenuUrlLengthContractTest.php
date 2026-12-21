<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 菜单地址与权限地址放宽到 255（#421）：升级脚本只改这两列长度，按 explode(';') 切分后为三条语句（先设会话 sql_mode）；
 * 菜单新增、修改在写库前拒绝超过 255 字符的地址，不依赖数据库静默截断。
 *
 * @preserveGlobalState disabled
 */
final class MenuUrlLengthContractTest extends TestCase
{
    public function testWideningScriptSplitsIntoThreeStatements(): void
    {
        $sql = $this->source('script/mysql-3.3.0-update.sql');
        $statements = array();
        foreach (explode(';', $sql) as $piece) {
            $code = trim((string) preg_replace('/^\s*--.*$/m', '', $piece));
            if ($code !== '') {
                $statements[] = $code;
            }
        }
        $this->assertSame(array(
            "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'",
            "ALTER TABLE ay_menu MODIFY url varchar(255) NOT NULL COMMENT '菜单地址'",
            "ALTER TABLE ay_role_level MODIFY level varchar(255) NOT NULL COMMENT '权限地址'",
        ), $statements);
    }

    public function testMenuAddAndModCheckUrlLengthBeforeWrite(): void
    {
        $source = $this->source('apps/admin/controller/system/MenuController.php');
        $this->assertSame(2, substr_count($source, '$this->checkMenuUrlLength($url);'), 'add 与 mod 都调用地址长度校验');

        $autofill = "\$url = '/' . M . '/' . \$mcode . '/index';";
        $check = '$this->checkMenuUrlLength($url);';

        $addCheck = strpos($source, $check);
        $this->assertGreaterThan(strpos($source, $autofill), $addCheck, 'add 在自动填充之后校验');
        $this->assertLessThan(strpos($source, '$this->model->addMenu('), $addCheck, 'add 在写库之前校验');

        $modCheck = strrpos($source, $check);
        $this->assertGreaterThan(strrpos($source, $autofill), $modCheck, 'mod 在自动填充之后校验');
        $this->assertLessThan(strpos($source, '$this->model->modMenu($mcode, $data, $actions)'), $modCheck, 'mod 在写库之前校验');
    }

    private function source(string $rel): string
    {
        $src = file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $this->assertIsString($src, $rel);
        return $src;
    }
}
