<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/UrlHomeCacheTest.php';

/**
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @covers \core\basic\Url::home
 * @preserveGlobalState disabled
 */
final class UrlHomeSubdirTest extends TestCase
{
    private const PREFIX = '/sub';

    protected function setUp(): void
    {
        if (!defined('TEST_ROOT')) {
            require dirname(__DIR__, 2) . '/bootstrap.php';
        }
        defined('SITE_INDEX_DIR') || define('SITE_INDEX_DIR', self::PREFIX);
        require_once CORE_PATH . '/basic/Config.php';
        require_once CORE_PATH . '/basic/Url.php';
        $this->setUrlCache(array());
    }

    public static function subdirCases(): array
    {
        $cases = array();
        foreach (UrlHomeCacheTest::expectations() as $type => $rows) {
            foreach ($rows as $i => $row) {
                $cases['subdir mode ' . $type . ' #' . $i] = array(
                    $type,
                    $row[0],
                    $row[1],
                    $row[2],
                    self::PREFIX . $row[3],
                );
            }
        }
        return $cases;
    }

    /**
     * @dataProvider subdirCases
     */
    public function testOutputMatchesExpectedForSubdir($type, $path, $suffix, $qs, $expected): void
    {
        $this->assertSame(self::PREFIX, SITE_INDEX_DIR);
        \ConfigStub::set(array('url_rule_type' => $type, 'url_rule_suffix' => '.html'));
        $this->assertSame($expected, \core\basic\Url::home($path, $suffix, $qs));
    }

    public function testCallOrderDoesNotChangeOutputInSubdir(): void
    {
        \ConfigStub::set(array('url_rule_type' => 2, 'url_rule_suffix' => '.html'));
        $this->assertSame('/sub/about_1', \core\basic\Url::home('/home/Index/about_1', false));
        $this->assertSame('/sub/about_1/', \core\basic\Url::home('about_1'));
        $this->assertCount(0, $this->getUrlCache());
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
