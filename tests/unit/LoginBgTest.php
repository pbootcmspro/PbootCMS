<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers tests/scripts/build_login_bg_svg.php login_bg_svg
 *
 * 运行：vendor/bin/phpunit --filter=LoginBg
 * 校验生成脚本输出的 SVG 源图安全可用、不随发布包分发，并检查登录页引用的默认 WebP 的编码和尺寸。
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

require TEST_ROOT . 'scripts/build_login_bg_svg.php';

return TestAssert::runSuite(function () {
    $theme = APP_PATH . '/admin/view/default';
    $svg = login_bg_svg();

    echo "=== SVG source is generated, not shipped ===\n";
    TestAssert::same(md5($svg), md5(login_bg_svg()), 'generator is deterministic');
    TestAssert::false(file_exists($theme . '/images/bg.svg'), 'bg.svg is not shipped in the admin theme');

    echo "=== SVG source is small, valid and inert ===\n";
    TestAssert::true(strlen($svg) <= 5120, 'SVG source is at most 5KB');
    $prev = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($svg);
    libxml_use_internal_errors($prev);
    TestAssert::true($doc !== false && $doc->getName() === 'svg', 'SVG source parses as svg');
    $body = str_replace('xmlns="http://www.w3.org/2000/svg"', '', $svg);
    foreach (array('<script', 'foreignObject', 'href', '//', '<image', '@import') as $needle) {
        TestAssert::false(stripos($body, $needle) !== false, 'SVG source has no ' . $needle);
    }
    TestAssert::false(preg_match('/\son\w+\s*=/i', $body) === 1, 'SVG source has no on* event attribute');

    echo "=== default login background is a 4K lossless WebP ===\n";
    $webp = (string) file_get_contents($theme . '/images/bg.webp');
    TestAssert::same('RIFF', substr($webp, 0, 4), 'WebP has a RIFF header');
    TestAssert::same('WEBPVP8L', substr($webp, 8, 8), 'default image uses lossless WebP encoding');
    TestAssert::true(substr($webp, 4, 4) === pack('V', strlen($webp) - 8), 'RIFF length matches the WebP file');
    // getimagesize() 从 PHP 7.1 起支持 WebP。
    if (PHP_VERSION_ID >= 70100) {
        $size = getimagesize($theme . '/images/bg.webp');
        TestAssert::true($size && $size[0] === 3840 && $size[1] === 2160, 'default background is 3840 x 2160');
    }

    echo "=== login.css uses bg.webp ===\n";
    $css = (string) file_get_contents($theme . '/css/login.css');
    TestAssert::contains($css, 'url(../images/bg.webp) no-repeat center / cover', 'login.css covers with bg.webp');
    TestAssert::notContains($css, 'bg.jpg', 'login.css no longer references bg.jpg');
    TestAssert::false(file_exists($theme . '/images/bg.jpg'), 'bg.jpg is removed');
});
