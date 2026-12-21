<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 单页推送地址与后台单页列表预览链接一致（#430）：推送经 parserLink() 生成，不再用 homeurl() 自拼；
 * apps/ 与 core/ 不再读取不存在的配置 url_rule_sort_suffix。
 *
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @preserveGlobalState disabled
 */
final class SinglePushLinkContractTest extends TestCase
{
    private const SINGLE = 'apps/admin/controller/content/SingleController.php';
    private const PREVIEW = 'apps/admin/view/default/content/single.html';
    private const PARSER_CALL = "parserLink(1, \$data->urlname, 'about', \$data->scode, \$data->filename)";

    public function testSingleControllerDoesNotBuildPushLinkWithHomeurl(): void
    {
        $code = $this->read(self::SINGLE);
        $this->assertStringNotContainsString('homeurl(', $code);
    }

    public function testSinglePushUsesParserLinkWithPreviewArguments(): void
    {
        $code = $this->read(self::SINGLE);
        $this->assertStringContainsString(self::PARSER_CALL, $code);
        $this->assertSame(3, substr_count($code, '$this->singleLink($data)'));
    }

    public function testPreviewUsesSameParserLinkArguments(): void
    {
        $this->assertStringContainsString(
            "parserLink(1,\$value->urlname,'about',\$value->scode,\$value->filename,'','')",
            $this->read(self::PREVIEW)
        );
    }

    public function testUrlRuleSortSuffixConfigIsNotReadInAppsOrCore(): void
    {
        $pattern = "/(config|get)\\(\\s*'url_rule_sort_suffix'/";
        foreach ($this->phpFiles(array('apps', 'core')) as $file) {
            $this->assertDoesNotMatchRegularExpression($pattern, $this->read($file), $file);
        }
    }

    private function phpFiles(array $dirs): array
    {
        $files = array();
        foreach ($dirs as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                dirname(__DIR__, 3) . '/' . $dir,
                FilesystemIterator::SKIP_DOTS
            ));
            foreach ($it as $info) {
                if ($info->isFile() && $info->getExtension() === 'php') {
                    $files[] = substr(str_replace('\\', '/', $info->getPathname()), strlen(dirname(__DIR__, 3)) + 1);
                }
            }
        }
        return $files;
    }

    private function read(string $rel): string
    {
        $src = file_get_contents(dirname(__DIR__, 3) . '/' . $rel);
        $this->assertIsString($src, $rel);
        return str_replace("\r\n", "\n", $src);
    }
}
