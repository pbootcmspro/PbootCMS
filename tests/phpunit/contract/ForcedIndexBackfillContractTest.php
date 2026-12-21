<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 前台列表强制索引补建：ParserModel 用 FORCE INDEX / INDEXED BY 引用的索引，3.2.26 两份脚本都要能补建；
 * V3.2.5–V3.2.20 的 upsql() 按 explode(';') 切分后逐段执行，只含注释的片段会报错中止升级。
 *
 * @preserveGlobalState disabled
 */
final class ForcedIndexBackfillContractTest extends TestCase
{
    public function testScriptsCreateEveryForcedIndex(): void
    {
        preg_match_all('/(?:FORCE INDEX \( |INDEXED BY\s+)`(\w+)`/', $this->source('apps/home/model/ParserModel.php'), $m);
        $names = array_values(array_unique($m[1]));
        $this->assertCount(3, $names, 'MySQL 与 SQLite 引用同一组索引');
        foreach (array('mysql', 'sqlite') as $db) {
            $sql = $this->source('script/' . $db . '-3.2.26-update.sql');
            foreach ($names as $name) {
                $this->assertMatchesRegularExpression('/CREATE (UNIQUE )?INDEX (IF NOT EXISTS )?' . $name . ' ON /', $sql, $db . ' 脚本补建 ' . $name);
            }
        }
    }

    public function testScriptsHaveNoCommentOnlyPiece(): void
    {
        foreach (array('mysql', 'sqlite') as $db) {
            foreach (explode(';', $this->source('script/' . $db . '-3.2.26-update.sql')) as $piece) {
                if (trim($piece) !== '') {
                    $this->assertNotSame('', trim((string) preg_replace('/^\s*--.*$/m', '', $piece)), $db . ' 脚本注释中不得出现分号');
                }
            }
        }
    }

    private function source(string $rel): string
    {
        $src = file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $this->assertIsString($src, $rel);
        return $src;
    }
}
