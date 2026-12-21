<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers core/weixin/WxWebAuth.php getAuthUser refreshAccessToken
 *
 * fix #409：access_token 失效时用 weixin_web_refresh_token 续期，不再误读 auth_refresh_token
 */

if (! defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

/**
 * @return array{ok:bool,redirect:bool,calls:array,session:array,nickname:?string,warnings:array,exit_code:int,raw:string}
 */
function wx_web_auth_run_probe($mode)
{
    $php = PHP_BINARY ?: 'php';
    $script = TEST_ROOT . 'scripts' . DIRECTORY_SEPARATOR . 'wx_web_auth_probe.php';
    $cmd = $php . ' ' . implode(' ', array_map('escapeshellarg', array($script, $mode)));

    $descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $pipes = array();
    $proc = proc_open($cmd, $descriptors, $pipes);
    if ($proc === false || (! is_resource($proc) && ! is_object($proc))) {
        return array(
            'ok' => false,
            'redirect' => false,
            'calls' => array(),
            'session' => array(),
            'nickname' => null,
            'warnings' => array('proc_open failed'),
            'exit_code' => -1,
            'raw' => ''
        );
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = (int) proc_close($proc);
    $raw = is_string($stdout) ? trim($stdout) : '';
    $decoded = json_decode($raw, true);
    if (! is_array($decoded)) {
        return array(
            'ok' => false,
            'redirect' => false,
            'calls' => array(),
            'session' => array(),
            'nickname' => null,
            'warnings' => array('invalid json: ' . $raw . ' stderr=' . trim((string) $stderr)),
            'exit_code' => $exitCode,
            'raw' => $raw
        );
    }

    return array(
        'ok' => ! empty($decoded['ok']),
        'redirect' => ! empty($decoded['redirect']),
        'calls' => isset($decoded['calls']) && is_array($decoded['calls']) ? $decoded['calls'] : array(),
        'session' => isset($decoded['session']) && is_array($decoded['session']) ? $decoded['session'] : array(),
        'nickname' => isset($decoded['nickname']) ? $decoded['nickname'] : null,
        'warnings' => isset($decoded['warnings']) && is_array($decoded['warnings']) ? $decoded['warnings'] : array(),
        'exit_code' => $exitCode,
        'raw' => $raw
    );
}

return TestAssert::runSuite(function () {
    echo "=== refresh_ok: renews with weixin_web_refresh_token ===\n";

    $res = wx_web_auth_run_probe('refresh_ok');
    TestAssert::same(array(), $res['warnings'], 'no Notice/Warning on refresh_ok');
    TestAssert::true($res['ok'], 'returns user info');
    TestAssert::false($res['redirect'], 'does not re-authorize');
    TestAssert::same('probe_user', $res['nickname'], 'nickname from userinfo');
    TestAssert::same(
        array('/sns/auth', '/sns/oauth2/refresh_token', '/sns/userinfo'),
        $res['calls'],
        'auth then refresh then userinfo'
    );
    TestAssert::same('new_token', isset($res['session']['weixin_web_access_token']) ? $res['session']['weixin_web_access_token'] : null, 'access_token updated');
    TestAssert::same('refresh_new', isset($res['session']['weixin_web_refresh_token']) ? $res['session']['weixin_web_refresh_token'] : null, 'refresh_token updated');

    echo "=== refresh_fail: invalid refresh_token re-authorizes ===\n";

    $res = wx_web_auth_run_probe('refresh_fail');
    TestAssert::same(array(), $res['warnings'], 'no Notice/Warning on refresh_fail');
    TestAssert::false($res['ok'], 'does not return user');
    TestAssert::true($res['redirect'], 'redirects to re-authorize');
    TestAssert::same(
        array('/sns/auth', '/sns/oauth2/refresh_token'),
        $res['calls'],
        'auth then failed refresh, no userinfo'
    );

    echo "=== empty_session: re-authorizes without WeChat API ===\n";

    $res = wx_web_auth_run_probe('empty_session');
    TestAssert::same(array(), $res['warnings'], 'no Notice/Warning on empty_session');
    TestAssert::false($res['ok'], 'does not return user');
    TestAssert::true($res['redirect'], 'redirects to re-authorize');
    TestAssert::same(array(), $res['calls'], 'no WeChat API calls');
});
