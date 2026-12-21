<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 菜单地址长度判定（#421）：255 以内通过；超过 255，或“前缀 + 20”超过 255 时返回提示。判定本身不 exit。
 *
 * @preserveGlobalState disabled
 */
final class MenuUrlLengthMessageTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        require_once APP_PATH . '/admin/controller/system/MenuController.php';
    }

    public static function urlProvider(): array
    {
        $prefix235 = '/' . str_repeat('a', 116) . '/' . str_repeat('b', 116) . '/';
        $prefix236 = '/' . str_repeat('a', 117) . '/' . str_repeat('b', 116) . '/';
        $msgLong = '菜单地址不能超过255个字符！';
        $msgPrefix = '菜单地址前缀过长，拼接按钮权限后不能超过255个字符！';
        return array(
            '255 个 ASCII 通过' => array(str_repeat('x', 255), null),
            '256 个 ASCII 拒绝' => array(str_repeat('x', 256), $msgLong),
            '255 个汉字通过' => array(str_repeat('汉', 255), null),
            '前缀加 20 恰好 255 通过' => array($prefix235 . str_repeat('x', 20), null),
            '前缀加 20 超过 255 拒绝' => array($prefix236 . str_repeat('x', 19), $msgPrefix),
        );
    }

    /**
     * @dataProvider urlProvider
     */
    public function testMenuUrlLengthError($url, $expected): void
    {
        $ref = new ReflectionClass('app\\admin\\controller\\system\\MenuController');
        $controller = $ref->newInstanceWithoutConstructor();
        $method = $ref->getMethod('menuUrlLengthError');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $this->assertSame($expected, $method->invoke($controller, $url));
    }
}
