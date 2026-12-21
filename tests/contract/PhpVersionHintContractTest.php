<?php

declare(strict_types=1);

/**
 * @suite contract
 * @covers get_server_info() PHP 版本提示链路 + PHP 版本三道声明的分工
 *
 * Issue #134 / #364 / #393：后台 PHP 版本低于推荐版本 8.4 时给出可关闭的软提示。
 * 本测试守护几条容易被后人"顺手改坏"的不变量：
 *  1. 判定必须走 PHP_VERSION_ID 整数比较，不得回退到 version_compare（预发布版会误判）
 *  2. $data['php_version'] 必须是裸 PHP_VERSION，不得夹带 HTML（该值会被拼进 /upgrade/check 上报）
 *  3. 运行底线 7.4：Check::checkPHP() 方法体内判定、init.php 先 checkPHP 后 checkApp、入口文件与 initEnv() 同用 PHP_VERSION_ID
 *  4. 首页顶部提示块位置、文案、公告链接、关闭按钮与 localStorage 记录；徽标条件保留
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

function php_hint_strip_comments(string $src): string
{
    $out = '';
    foreach (token_get_all($src) as $token) {
        if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
            $out .= str_repeat("\n", substr_count($token[1], "\n"));
        } else {
            $out .= is_array($token) ? $token[1] : $token;
        }
    }
    return $out;
}

function php_hint_slice(string $src, string $start, string $end): string
{
    $from = strpos($src, $start);
    if ($from === false) {
        return '';
    }
    $to = strpos($src, $end, $from + strlen($start));
    return $to === false ? '' : substr($src, $from, $to - $from);
}

return TestAssert::runSuite(function () {
    $handle = file_get_contents(CORE_PATH . '/function/handle.php');
    TestAssert::false($handle === false, 'handle.php readable');
    $handleCode = php_hint_strip_comments($handle);

    echo "=== get_server_info: php_version 保持裸 PHP_VERSION ===\n";
    TestAssert::contains($handleCode, "\$data['php_version'] = PHP_VERSION;", 'php_version is raw PHP_VERSION');
    TestAssert::notContains($handleCode, "\$data['php_version'] = PHP_VERSION .", 'php_version not concatenated');
    TestAssert::notContains($handleCode, "\$data['php_version'] .=", 'php_version not appended to');

    echo "=== get_server_info: 推荐版本 8.4，用 PHP_VERSION_ID 判定 ===\n";
    TestAssert::contains(
        $handleCode,
        "\$data['php_version_low'] = PHP_VERSION_ID < 80400;",
        'php_version_low uses PHP_VERSION_ID < 80400'
    );
    TestAssert::notContains($handleCode, "\$data['php_version_low'] = PHP_VERSION_ID < 70400;", 'php_version_low not back to 7.4');
    TestAssert::notContains($handleCode, "\$data['php_version_low'] = version_compare", 'php_version_low avoids version_compare');
    TestAssert::contains($handleCode, "\$data['php_min_version'] = '8.4';", 'php_min_version is 8.4');

    echo "=== version_compare 会把预发布版误判为过低，故不可回退 ===\n";
    TestAssert::true(
        version_compare('7.4.0-dev', '7.4.0', '<'),
        'version_compare misjudges 7.4.0-dev as lower than 7.4.0'
    );
    TestAssert::true(
        version_compare('8.4.0RC1', '8.4.0', '<'),
        'version_compare misjudges 8.4.0RC1 as lower than 8.4.0'
    );

    echo "=== Check::checkPHP() 方法体内判定 7.4 ===\n";
    $check = file_get_contents(CORE_PATH . '/basic/Check.php');
    TestAssert::false($check === false, 'Check.php readable');
    $checkPhp = php_hint_slice(php_hint_strip_comments($check), 'public static function checkPHP()', 'public static function ');
    TestAssert::true($checkPhp !== '', 'checkPHP() body located');
    TestAssert::contains($checkPhp, 'if (PHP_VERSION_ID < 70400) {', 'checkPHP gates on PHP_VERSION_ID < 70400');
    TestAssert::contains($checkPhp, "error('您服务器的PHP版本太低，本程序要求版本不小于 7.4');", 'checkPHP errors with 7.4 message');
    TestAssert::notContains($checkPhp, 'version_compare', 'checkPHP avoids version_compare');

    echo "=== init.php 先 checkPHP 再 checkApp ===\n";
    $init = file_get_contents(CORE_PATH . '/init.php');
    TestAssert::false($init === false, 'init.php readable');
    $initCode = php_hint_strip_comments($init);
    $phpAt = strpos($initCode, 'Check::checkPHP();');
    $appAt = strpos($initCode, 'Check::checkApp();');
    TestAssert::true($phpAt !== false, 'init.php calls Check::checkPHP()');
    TestAssert::true($appAt !== false, 'init.php calls Check::checkApp()');
    TestAssert::true($phpAt !== false && $appAt !== false && $phpAt < $appAt, 'checkPHP runs before checkApp');

    echo "=== 入口文件用 PHP_VERSION_ID 判定 7.4 ===\n";
    foreach (array('index.php', 'admin.php', 'api.php') as $entry) {
        $src = file_get_contents(ROOT_PATH . $entry);
        TestAssert::false($src === false, $entry . ' readable');
        $code = php_hint_strip_comments($src);
        TestAssert::contains($code, 'if (PHP_VERSION_ID < 70400) {', $entry . ' gates on PHP_VERSION_ID < 70400');
        TestAssert::notContains($code, 'version_compare(PHP_VERSION', $entry . ' avoids version_compare');
    }

    echo "=== initEnv() 用 PHP_VERSION_ID，低于 8.4 时推荐升级 ===\n";
    $index = file_get_contents(APP_PATH . '/admin/controller/IndexController.php');
    TestAssert::false($index === false, 'IndexController readable');
    $initEnv = php_hint_slice(php_hint_strip_comments($index), 'private function initEnv()', "'name' => 'SQLite 扩展'");
    TestAssert::true($initEnv !== '', 'initEnv() located');
    TestAssert::contains($initEnv, '$phpOk = PHP_VERSION_ID >= 70400;', 'initEnv passes from 7.4');
    TestAssert::contains($initEnv, "PHP_VERSION_ID < 80400 ? '，推荐升级到 8.4。'", 'initEnv recommends 8.4 below 8.4');
    TestAssert::notContains($initEnv, 'version_compare', 'initEnv avoids version_compare');
    TestAssert::notContains($initEnv, '建议不低于 7.4', 'initEnv drops outdated 7.4 advice');

    echo "=== 后台模板：标签文案、提示条件、上报参数 ===\n";
    $views = array(
        'home' => APP_PATH . '/admin/view/default/system/home.html',
        'server' => APP_PATH . '/admin/view/default/system/server.html',
    );
    foreach ($views as $name => $path) {
        $tpl = file_get_contents($path);
        TestAssert::false($tpl === false, $name . '.html readable');
        TestAssert::contains($tpl, '<th>PHP版本</th>', $name . '.html label is PHP版本');
        TestAssert::notContains($tpl, '<th>PHP版</th>', $name . '.html has no truncated PHP版 label');
        TestAssert::contains(
            $tpl,
            '<span class="layui-badge layui-bg-orange">建议升级到 {$server->php_min_version}+</span>',
            $name . '.html keeps upgrade badge'
        );
        TestAssert::same(
            preg_match_all('/\{if\(/', $tpl),
            preg_match_all('/\{\/if\}/', $tpl),
            $name . '.html if/endif balanced'
        );
    }

    $home = file_get_contents($views['home']);
    TestAssert::contains(
        $home,
        '&php={$server->php_version}',
        'home.html still reports raw php_version to /upgrade/check (#118)'
    );
    TestAssert::same(
        2,
        preg_match_all('/\{if\(\[\$server->php_version_low\]\)\}/', $home),
        'home.html hints on php_version_low twice (top banner + inline badge)'
    );

    $server = file_get_contents($views['server']);
    TestAssert::same(
        1,
        preg_match_all('/\{if\(\[\$server->php_version_low\]\)\}/', $server),
        'server.html hints on php_version_low exactly once (inline badge)'
    );

    echo "=== 首页顶部提示块位置 ===\n";
    TestAssert::contains(
        $home,
        '{if(![$dbsecurity]||![$session.pwsecurity]||[$schema_pending])}',
        'home.html top notice includes security and schema_pending'
    );

    $securityStart = strpos($home, '{if(![$dbsecurity]||![$session.pwsecurity]||[$schema_pending])}');
    TestAssert::true($securityStart !== false, 'notice block start found');
    $securityQuoteEnd = $securityStart === false ? false : strpos($home, '</blockquote>', $securityStart);
    TestAssert::true($securityQuoteEnd !== false, 'security blockquote end found');
    $securityBlock = substr($home, $securityStart, $securityQuoteEnd - $securityStart);
    TestAssert::notContains($securityBlock, 'php_version_low', 'security block does not mix in php_version_low hint');

    $bannerStart = strpos($home, '{if([$server->php_version_low])}');
    TestAssert::true($bannerStart !== false, 'php version banner start found');
    TestAssert::true($bannerStart > $securityQuoteEnd, 'php version banner is after security blockquote');

    $loginPos = strpos($home, '当前登录用户');
    TestAssert::true($loginPos !== false, 'login info block found');
    TestAssert::true($bannerStart < $loginPos, 'php version banner is before login info block');

    $cmsNamePos = strpos($home, "{if(CMSNAME=='PbootCMS')}", $loginPos);
    TestAssert::true($cmsNamePos !== false, 'CMSNAME system-info gate found after login info');
    TestAssert::true($bannerStart < $cmsNamePos, 'php version banner is outside CMSNAME system-info gate');

    echo "=== 首页顶部提示块文案与公告链接 ===\n";
    $bannerBlock = substr($home, $bannerStart, $loginPos - $bannerStart);
    TestAssert::contains(
        $bannerBlock,
        '当前 PHP 版本：{$server->php_version}，推荐升级到 PHP {$server->php_min_version}。该提示不影响网站和后台使用。',
        'banner contains recommendation copy'
    );
    TestAssert::notContains($bannerBlock, 'V3.3.0 起将不再支持', 'banner drops transition copy');
    TestAssert::contains(
        $bannerBlock,
        'href="https://www.pbootcms.com/system-notice/460.html"',
        'banner links to upgrade announcement'
    );
    TestAssert::contains($bannerBlock, 'target="_blank"', 'banner link opens in new window');
    TestAssert::contains($bannerBlock, 'rel="noopener"', 'banner link has rel=noopener');
    TestAssert::contains($bannerBlock, "{if(CMSNAME=='PbootCMS')}", 'announcement link gated by CMSNAME==PbootCMS');
    TestAssert::notContains($bannerBlock, 'id="note"', 'banner does not reuse #note id');

    echo "=== 首页顶部提示块关闭与 localStorage 记录 ===\n";
    TestAssert::contains($bannerBlock, 'id="php-hint"', 'banner has php-hint id');
    TestAssert::contains($bannerBlock, 'id="php-hint-close"', 'banner has close button');
    TestAssert::contains($bannerBlock, "var key = 'pboot_php_hint_closed';", 'banner uses pboot_php_hint_closed key');
    TestAssert::contains($bannerBlock, "var ver = '{\$server->php_min_version}';", 'banner stores recommended version');
    TestAssert::contains($bannerBlock, "document.getElementById('php-hint-close').onclick", 'close button bound');

    $script = php_hint_slice($bannerBlock, '<script>', '</script>');
    TestAssert::true($script !== '', 'banner inline script located');
    TestAssert::same(2, substr_count($script, 'try {'), 'storage read and write both wrapped in try');
    TestAssert::same(2, substr_count($script, 'catch (e)'), 'storage read and write both caught');
    $readTry = strpos($script, 'try {');
    $readAt = strpos($script, 'window.localStorage.getItem(key) === ver');
    $writeTry = strpos($script, 'try {', $readTry + 1);
    $writeAt = strpos($script, 'window.localStorage.setItem(key, ver);');
    TestAssert::true($readAt !== false && $readAt > $readTry && $readAt < $writeTry, 'getItem is inside the first try');
    TestAssert::true($writeAt !== false && $writeAt > $writeTry, 'setItem is inside the second try');
    $hideAt = strpos($script, "box.style.display = 'none';", strpos($script, '.onclick'));
    TestAssert::true($hideAt !== false && $hideAt < $writeTry, 'close hides banner before touching storage');
    TestAssert::same(0, preg_match('/\{[A-Z_]+\}|\{if\(|\[\$|\$\{/', $script), 'inline script avoids template parser syntax');
});
