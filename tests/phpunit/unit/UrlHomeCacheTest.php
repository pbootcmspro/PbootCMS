<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Url::home 输出只由参数和配置决定（#430）：与调用顺序无关，且不再写入 Url::$urls 静态缓存。
 *
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @covers \core\basic\Url::home
 * @preserveGlobalState disabled
 */
final class UrlHomeCacheTest extends TestCase
{
    protected function setUp(): void
    {
        if (!defined('TEST_ROOT')) {
            require dirname(__DIR__, 2) . '/bootstrap.php';
        }
        defined('SITE_INDEX_DIR') || define('SITE_INDEX_DIR', '');
        require_once CORE_PATH . '/basic/Config.php';
        require_once CORE_PATH . '/basic/Url.php';
        $this->setUrlCache(array());
    }

    /**
     * 每行：路径、后缀参数、查询参数、期望输出（SITE_INDEX_DIR 为空，即根目录安装）
     */
    public static function expectations(): array
    {
        return array(
            1 => array(
                array('about_1', null, null, '/index.php/about_1/'),
                array('about_1', true, null, '/index.php/about_1.html'),
                array('about_1', false, null, '/index.php/about_1'),
                array('about_1', null, 'p=2', '/index.php/about_1/?p=2'),
                array('about_1', true, 'p=2', '/index.php/about_1.html?p=2'),
                array('/home/Index/about_1', false, null, '/index.php/about_1'),
                array('', null, null, '/index.php/'),
            ),
            2 => array(
                array('about_1', null, null, '/about_1/'),
                array('about_1', true, null, '/about_1.html'),
                array('about_1', false, null, '/about_1'),
                array('about_1', null, 'p=2', '/about_1/?p=2'),
                array('about_1', true, 'p=2', '/about_1.html?p=2'),
                array('/home/Index/about_1', false, null, '/about_1'),
                array('', null, null, '/'),
            ),
            3 => array(
                array('about_1', null, null, '/?about_1/'),
                array('about_1', true, null, '/?about_1.html'),
                array('about_1', false, null, '/?about_1'),
                array('about_1', null, 'p=2', '/?about_1/&p=2'),
                array('about_1', true, 'p=2', '/?about_1.html&p=2'),
                array('/home/Index/about_1', false, null, '/?about_1'),
                array('', null, null, '/?'),
            ),
        );
    }

    public static function homeCases(): array
    {
        $cases = array();
        foreach (self::expectations() as $type => $rows) {
            foreach ($rows as $i => $row) {
                $cases['mode ' . $type . ' #' . $i] = array($type, $row[0], $row[1], $row[2], $row[3]);
            }
        }
        return $cases;
    }

    /**
     * @dataProvider homeCases
     */
    public function testOutputMatchesExpectedForEachMode($type, $path, $suffix, $qs, $expected): void
    {
        $this->setUrlRuleType($type);
        $this->assertSame($expected, \core\basic\Url::home($path, $suffix, $qs));
    }

    public function testCallOrderDoesNotChangeOutput(): void
    {
        foreach (self::expectations() as $type => $rows) {
            $this->setUrlRuleType($type);
            foreach ($rows as $prior) {
                foreach ($rows as $row) {
                    \core\basic\Url::home($prior[0], $prior[1], $prior[2]);
                    $this->assertSame(
                        $row[3],
                        \core\basic\Url::home($row[0], $row[1], $row[2]),
                        'mode ' . $type . ': ' . var_export($row[0], true) . ' after ' . var_export($prior[0], true)
                    );
                }
            }
        }
    }

    public function testRepeatedCallsDoNotPopulateUrlCache(): void
    {
        $this->setUrlRuleType(2);
        for ($i = 0; $i < 100; $i++) {
            \core\basic\Url::home('page_' . $i, null);
            \core\basic\Url::home('page_' . $i, true, 'p=' . $i);
            \core\basic\Url::home('/home/Index/page_' . $i, false);
        }
        $this->assertCount(0, $this->getUrlCache());
    }

    private function setUrlRuleType($type): void
    {
        \ConfigStub::set(array('url_rule_type' => $type, 'url_rule_suffix' => '.html'));
    }

    private function getUrlCache(): array
    {
        $prop = new ReflectionProperty(\core\basic\Url::class, 'urls');
        if (PHP_VERSION_ID < 80100) {
            $prop->setAccessible(true);
        }
        return $prop->getValue(null);
    }

    private function setUrlCache(array $value): void
    {
        $prop = new ReflectionProperty(\core\basic\Url::class, 'urls');
        if (PHP_VERSION_ID < 80100) {
            $prop->setAccessible(true);
        }
        $prop->setValue(null, $value);
    }
}
