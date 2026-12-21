<?php

/**
 * WxWebAuth::getAuthUser() 独立进程探测（桩掉 session / get_url 等）
 *
 * 用法: php tests/scripts/wx_web_auth_probe.php <mode>
 *
 * mode:
 *   refresh_ok    — access_token 失效、refresh_token 有效 → 续期并返回用户
 *   refresh_fail  — access_token 失效、refresh_token 失效 → 重新授权
 *   empty_session — session 为空 → 重新授权
 *
 * 输出 JSON:
 *   {"ok":bool,"redirect":bool,"calls":[],"session":{},"nickname":string|null,"warnings":[]}
 */

namespace core\basic {

    class Config
    {

        public static function get($key)
        {
            $map = array(
                'weixin_appid' => 'test_appid',
                'weixin_secret' => 'test_secret',
                'weixin_redirect' => ''
            );
            return isset($map[$key]) ? $map[$key] : '';
        }
    }
}

namespace {

    ini_set('display_errors', '0');
    error_reporting(E_ALL);

    $mode = isset($argv[1]) ? (string) $argv[1] : '';
    if ($mode === '') {
        fwrite(STDERR, "missing mode\n");
        exit(2);
    }

    $sourcePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR;
    $sourcePath = realpath($sourcePath) . DIRECTORY_SEPARATOR;

    $GLOBALS['WX_PROBE'] = array(
        'ok' => false,
        'redirect' => false,
        'calls' => array(),
        'session' => array(),
        'nickname' => null,
        'warnings' => array()
    );

    switch ($mode) {
        case 'refresh_ok':
            $GLOBALS['WX_SESSION'] = array(
                'weixin_web_access_token' => 'expired_token',
                'weixin_web_openid' => 'oid_1',
                'weixin_web_refresh_token' => 'refresh_ok'
            );
            break;
        case 'refresh_fail':
            $GLOBALS['WX_SESSION'] = array(
                'weixin_web_access_token' => 'expired_token',
                'weixin_web_openid' => 'oid_1',
                'weixin_web_refresh_token' => 'refresh_bad'
            );
            break;
        case 'empty_session':
            $GLOBALS['WX_SESSION'] = array();
            break;
        default:
            fwrite(STDERR, "unknown mode: $mode\n");
            exit(2);
    }

    set_error_handler(function ($errno, $errstr) {
        $GLOBALS['WX_PROBE']['warnings'][] = $errstr;
        return true;
    });

    register_shutdown_function(function () {
        $out = $GLOBALS['WX_PROBE'];
        $out['session'] = isset($GLOBALS['WX_SESSION']) ? $GLOBALS['WX_SESSION'] : array();
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
    });

    function get($key)
    {
        return null;
    }

    function session($key, $value = null)
    {
        if (func_num_args() > 1) {
            $GLOBALS['WX_SESSION'][$key] = $value;
            return;
        }
        return isset($GLOBALS['WX_SESSION'][$key]) ? $GLOBALS['WX_SESSION'][$key] : null;
    }

    function get_uniqid()
    {
        return 'nonce';
    }

    function get_current_url()
    {
        $GLOBALS['WX_PROBE']['redirect'] = true;
        return 'http://site.test/page';
    }

    function is_https()
    {
        return false;
    }

    function error($msg)
    {
        $GLOBALS['WX_PROBE']['warnings'][] = (string) $msg;
        exit(1);
    }

    function get_url($url)
    {
        $path = parse_url($url, PHP_URL_PATH);
        $GLOBALS['WX_PROBE']['calls'][] = $path;

        if (strpos($url, '/sns/auth?') !== false) {
            return '{"errcode":40001,"errmsg":"invalid credential"}';
        }
        if (strpos($url, '/sns/oauth2/refresh_token?') !== false) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            // 只有带上 session 中的有效 refresh_token 才续期成功，读错令牌时测试会失败
            if (isset($query['refresh_token']) && $query['refresh_token'] === 'refresh_ok') {
                return '{"access_token":"new_token","refresh_token":"refresh_new","openid":"oid_1"}';
            }
            return '{"errcode":40030,"errmsg":"invalid refresh_token"}';
        }
        if (strpos($url, '/sns/userinfo?') !== false) {
            return '{"openid":"oid_1","nickname":"probe_user"}';
        }
        return '{}';
    }

    require $sourcePath . 'core/weixin/WxWebAuth.php';

    $auth = new \core\weixin\WxWebAuth();
    $user = $auth->getAuthUser();
    $GLOBALS['WX_PROBE']['ok'] = true;
    $GLOBALS['WX_PROBE']['nickname'] = isset($user->nickname) ? (string) $user->nickname : null;
}
