<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 内容写入后统一清理页面缓存（#427）：15 个写入入口在成功分支内各调用一次，失败与回滚分支不调用。
 *
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @preserveGlobalState disabled
 */
final class ContentAfterWriteContractTest extends TestCase
{
    private const CONTENT = 'apps/admin/controller/content/ContentController.php';
    private const SINGLE = 'apps/admin/controller/content/SingleController.php';
    private const SORT = 'apps/admin/controller/content/ContentSortController.php';

    public function testHelperIsDefinedWithoutRequestOrCacheSwitchDependencies(): void
    {
        $code = $this->read('apps/common/function.php');
        $this->assertSame(1, substr_count($code, 'function content_after_write('));
        $body = $this->method($code, 'content_after_write');
        $this->assertStringContainsString("purge_runtime_cache(RUN_PATH, 'cache')", $body);
        foreach (array('post(', 'session(', 'tpl_html_cache') as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $body, 'helper must not use ' . $forbidden);
        }
    }

    public function testContentControllerCallSites(): void
    {
        $code = $this->read(self::CONTENT);
        $this->assertSame(8, substr_count($code, 'content_after_write('));

        $add = $this->method($code, 'add');
        $this->assertSame(1, substr_count($add, 'content_after_write('));
        $this->assertCallOrdered($add, "content_after_write('add', array(\$id));",
            "\$this->log('新增文章成功！');", "success(\$msg, \$contentBack);", 'add');

        $del = $this->method($code, 'del');
        $this->assertSame(2, substr_count($del, 'content_after_write('));
        $this->assertCallOrdered($del, "content_after_write('delete', (array) \$list);",
            "\$this->log('批量删除文章成功！');", "success('批量删除成功！', \$back);", 'batch delete');
        $this->assertCallOrdered($del, "content_after_write('delete', array(\$id));",
            "\$this->log('删除文章' . \$id . '成功！');", "success('删除成功！', \$back);", 'delete');

        $mod = $this->method($code, 'mod');
        $this->assertSame(5, substr_count($mod, 'content_after_write('));
        $this->assertCallOrdered($mod, "content_after_write('sort', (array) \$listall);",
            "\$this->log('修改内容排序成功！');", "json(1, array('sorting'", 'sort');
        $this->assertCallOrdered($mod, "content_after_write('copy', (array) \$list);",
            "\$this->log('复制内容成功！');", "success('复制内容成功！', \$back);", 'copy');
        $this->assertCallOrdered($mod, "content_after_write('move', (array) \$list);",
            "\$this->log('移动内容成功！');", "success('移动内容成功！', \$back);", 'move');
        $this->assertCallOrdered($mod, "content_after_write('status', array(\$id));",
            "admin_saved(\$this->model->modContent(\$id, \$posted[0]", "success('修改成功！', \$listUrl);", 'article status');
        $this->assertCallOrdered($mod, "content_after_write('mod', array(\$id));",
            "\$this->log('修改文章' . \$id . '成功！');", "success(\$msg, \$contentBack);", 'article mod');
    }

    public function testSingleControllerCallSites(): void
    {
        $code = $this->read(self::SINGLE);
        $this->assertSame(3, substr_count($code, 'content_after_write('));

        $del = $this->method($code, 'del');
        $this->assertSame(1, substr_count($del, 'content_after_write('));
        $this->assertCallOrdered($del, "content_after_write('delete', array(\$id));",
            "\$this->log('删除单页内容' . \$id . '成功！');", "success('删除成功！', \$back);", 'single delete');

        $mod = $this->method($code, 'mod');
        $this->assertSame(2, substr_count($mod, 'content_after_write('));
        $this->assertCallOrdered($mod, "content_after_write('status', array(\$id));",
            "admin_saved(\$this->model->modSingle(\$id, \$posted[0]", "success('修改成功！', \$listUrl);", 'single status');
        $this->assertCallOrdered($mod, "content_after_write('mod', array(\$id));",
            "\$this->log('修改单页内容' . \$id . '成功！');", "success(\$msg, \$singleBack);", 'single mod');
    }

    public function testContentSortControllerCallSites(): void
    {
        $code = $this->read(self::SORT);
        $this->assertSame(4, substr_count($code, 'content_after_write('));

        $del = $this->method($code, 'del');
        $this->assertSame(2, substr_count($del, 'content_after_write('));
        $this->assertCallOrdered($del, "content_after_write('sort_cascade', array());",
            "\$this->log('批量删除栏目成功！');", "success('批量删除成功！', \$back);", 'sort batch delete');
        $this->assertCallOrdered($del, "content_after_write('sort_cascade', array());",
            "\$this->log('删除数据内容栏目' . \$scode . '成功！');", "success('删除成功！', \$back);", 'sort delete');

        $mod = $this->method($code, 'mod');
        $this->assertSame(1, substr_count($mod, 'content_after_write('));
        $this->assertCallOrdered($mod, "content_after_write('sort_outlink', array());",
            'if ($outlink) {', '} elseif (! $this->model->findContent($scode))', 'outlink single');

        $this->assertSame(0, substr_count($this->method($code, 'add'), 'content_after_write('),
            'sort add() covered through addSingle()');
        $addSingle = $this->method($code, 'addSingle');
        $this->assertSame(1, substr_count($addSingle, 'content_after_write('));
        $this->assertCallOrdered($addSingle, "content_after_write('add', array());",
            'if ($this->model->addSingle($data)) {', 'return true;', 'addSingle');
    }

    private function assertCallOrdered(string $body, string $call, string $after, string $before, string $label): void
    {
        $posAfter = strpos($body, $after);
        $this->assertNotFalse($posAfter, $label . ': anchor after found');
        $posCall = strpos($body, $call, $posAfter);
        $this->assertNotFalse($posCall, $label . ': call after anchor');
        $posBefore = strpos($body, $before, $posAfter);
        $this->assertNotFalse($posBefore, $label . ': anchor before found');
        $this->assertLessThan($posBefore, $posCall, $label . ': call before response');
    }

    private function method(string $code, string $name): string
    {
        $pos = strpos($code, 'function ' . $name . '(');
        $this->assertNotFalse($pos, $name . ' found');
        $brace = strpos($code, '{', $pos);
        $depth = 0;
        $len = strlen($code);
        for ($i = $brace; $i < $len; $i++) {
            if ($code[$i] === '{') {
                $depth++;
            } elseif ($code[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($code, $brace, $i - $brace + 1);
                }
            }
        }
        $this->fail($name . ' body not closed');
    }

    private function read(string $rel): string
    {
        $src = file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $this->assertIsString($src, $rel);
        return str_replace("\r\n", "\n", $src);
    }
}
