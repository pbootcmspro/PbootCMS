<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 * @date 2017年11月4日
 *  系统基础类
 */
namespace core\basic;

use core\log\LogError;

class Basic
{

    protected static $models = array();

    const FATAL_LEVELS = E_ERROR | E_RECOVERABLE_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;

    private static $loggedErrors = array();

    private static $reporting = false;

    // 实现类文件自动加载
    public static function autoLoad($className)
    {
        //oss类跳过
        if( strstr($className,'OSS')){
            return;
        }
        if (substr($className, 0, 4) == 'core') { // 框架类文件命名空间转换
            $class_file = CORE_PATH . '/' . str_replace('\\', '/', substr($className, 5)) . '.php';
        } elseif (substr($className, 0, 3) == 'app') { // 应用类文件命名空间转换
            $class_file = APP_PATH . '/' . str_replace('\\', '/', substr($className, 4)) . '.php';
        } elseif (strpos($className, '\\')) { // 如果带有命名空间，使用全路径载入
            $class_file = ROOT_PATH . '/' . str_replace('\\', '/', $className) . '.php';
        } else { // 默认载入内核基础目录下文件
            $class_file = CORE_PATH . '/basic/' . $className . '.php';
        }
        if (! file_exists($class_file)) {
            return;
        }
        require $class_file;
    }

    // 自定义错误函数
    public static function errorHandler($errno, $errstr, $errfile, $errline)
    {
        if (self::$reporting) {
            return true;
        }
        if (! ($errno & self::FATAL_LEVELS) && ! (error_reporting() & $errno)) {
            // 非致命错误没有包含在error_reporting里，如加了@的错误则不报告
            return;
        }
        // 日志只记10层，加上要去掉的本函数共取11层
        $frames = array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 11), 1);
        if ($errno & self::FATAL_LEVELS) {
            self::report(self::levelName($errno), $errstr, $errfile, $errline, $frames);
            return true;
        }
        $key = $errno . '|' . $errfile . '|' . $errline;
        if (! isset(self::$loggedErrors[$key])) {
            self::$loggedErrors[$key] = true;
            self::writeErrorLog(self::levelName($errno), $errstr, $errfile, $errline, $frames);
        }
        return true;
    }

    // 异常捕获
    public static function exceptionHandler($exception)
    {
        self::report('EXCEPTION', get_class($exception) . ': ' . $exception->getMessage(), $exception->getFile(), $exception->getLine(), $exception->getTrace());
    }

    // 致命错误捕获
    public static function shutdownFunction()
    {
        if (self::$reporting) {
            return;
        }
        $error = error_get_last();
        if ($error && ($error['type'] & self::FATAL_LEVELS)) {
            if (strpos($error['message'], 'Allowed memory size') !== false) {
                @ini_set('memory_limit', (string) (memory_get_usage(true) + 32 * 1024 * 1024));
            }
            self::report(self::levelName($error['type']), $error['message'], $error['file'], $error['line'], array());
        }
    }

    private static function report($level, $message, $file, $line, array $frames)
    {
        if (self::$reporting) {
            return;
        }
        self::$reporting = true;
        $id = self::writeErrorLog($level, $message, $file, $line, $frames);
        $debug = false;
        try {
            $debug = Config::get('debug');
        } catch (\Throwable $e) {
            $debug = false;
        }
        if ($debug) {
            $info = '<h3>' . self::escapeError($level) . ":</h3>\n";
            $info .= '<p><b>Desc:</b> ' . self::escapeError($message) . ";</p>\n";
            $info .= '<p><b>File:</b> ' . self::escapeError($file) . ";</p>\n";
            $info .= '<p><b>Line:</b> ' . self::escapeError($line) . ";</p>\n";
            $info .= '<p><b>Id:</b> ' . self::escapeError($id) . ";</p>\n";
        } else {
            $info = '系统运行错误，请稍后重试或联系管理员！错误编号：' . $id;
        }
        error($info);
    }

    // 写错误日志并返回编号；日志类无法载入时（如升级中途缺文件）改写PHP错误日志
    private static function writeErrorLog($level, $message, $file, $line, array $frames)
    {
        try {
            return LogError::write($level, $message, $file, $line, $frames);
        } catch (\Throwable $e) {
            $id = date('YmdHis') . '-' . substr(md5(uniqid('', true)), 0, 6);
            $text = $id . ' ' . $level . ' ' . $file . ':' . $line . ' ' . $message;
            @error_log('[PbootCMS][error] ' . str_replace(array("\r", "\n", "\t"), ' ', $text));
            return $id;
        }
    }

    private static function levelName($errno)
    {
        switch ($errno) {
            case E_ERROR:
                return 'ERROR';
            case E_CORE_ERROR:
                return 'CORE_ERROR';
            case E_COMPILE_ERROR:
                return 'COMPILE_ERROR';
            case E_USER_ERROR:
                return 'USER_ERROR';
            case E_RECOVERABLE_ERROR:
                return 'RECOVERABLE_ERROR';
            case E_WARNING:
                return 'WARNING';
            case E_NOTICE:
                return 'NOTICE';
            case E_DEPRECATED:
                return 'DEPRECATED';
            case E_USER_WARNING:
                return 'USER_WARNING';
            case E_USER_NOTICE:
                return 'USER_NOTICE';
            case E_USER_DEPRECATED:
                return 'USER_DEPRECATED';
            default:
                return 'UNKNOWN';
        }
    }

    private static function escapeError($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // 会话处理程序设置
    public static function setSessionHandler()
    {
        if (ini_get('session.auto_start')) {
            return;
        }

        // 配置会话安全参数
        session_name('PbootSystem');
        ini_set("session.use_trans_sid", 0);
        ini_set("session.use_cookies", 1);
        ini_set("session.use_only_cookies", 1);
        session_set_cookie_params(0, SITE_DIR . '/', null, null, false);

        switch (Config::get('session.handler')) {
            case 'memcache':
                if (! extension_loaded('memcache'))
                    error('PHP运行环境未安装memcache.dll扩展！');
                $save_path = Config::get('session.path');
                if (! $save_path)
                    error('memcache 会话存储未配置 session.path！');
                session_set_save_handler(new MemcacheSessionHandler($save_path), true);
                break;
            default:
                if (Config::get('session_in_sitepath')) {
                    $save_path = RUN_PATH . '/session/';
                    if (! check_dir($save_path, true))
                        error('设置的会话目录创建失败！' . $save_path);
                    ini_set("session.save_handler", "files");
                    $depth = 1;
                    ini_set("session.save_path", $depth . ';' . $save_path);
                    if (! is_dir($save_path . '/0/0') || ! is_dir($save_path . '/v/v')) {
                        create_session_dir($save_path, $depth);
                    }
                }
                break;
        }
    }

    // 实例化模型
    public static function createModel($name = null, $new = false)
    {
        // 自动同名模型控制器
        if (! $name)
            $name = C;

        // 获取类名
        if (strpos($name, '.') !== false) {
            $path = explode('.', $name);
            $class_name = '\\app\\' . $path[0] . '\\model';
            $len = count($path);
            for ($i = 1; $i < $len - 1; $i ++) {
                $class_name .= '\\' . $path[$i];
            }
            $class_name .= '\\' . ucfirst($path[$i]) . 'Model';
        } else {
            $class_name = '\\app\\' . M . '\\model\\' . ucfirst($name) . 'Model';
        }

        // 根据需要实例化
        $key = md5($class_name);
        if (! isset(self::$models[$key]) || $new) {
            self::$models[$key] = new $class_name();
        }

        return self::$models[$key];
    }

    // 创建数据接口
    public static function createApi($args = null)
    {
        // 直接调用方式
        if (! is_array($args)) {
            $args = func_get_args();
        }

        // 分离参数
        $name = $args[0];
        unset($args[0]);
        $param = $args;

        // 如果只是传递了方法，则自动完善模块及模型控制器
        if (strpos($name, '.') === false) {
            $name = M . '.' . C . '.' . $name;
        }

        $path = explode('.', $name); // 第一个为模块 $path[0]，倒数第二个为模型$path[$i]，倒数第一个为方法$path[$i+1]
        $class_name = '\\app\\' . $path[0] . '\\model';
        $len = count($path);
        for ($i = 1; $i < $len - 2; $i ++) {
            $class_name .= '\\' . $path[$i];
        }
        $class_name .= '\\' . ucfirst($path[$i]) . 'Model';
        $key = md5($class_name);

        if (isset(self::$models[$key])) {
            $model = self::$models[$key];
        } else {
            $model = new $class_name();
            self::$models[$key] = $model;
        }

        // 调取接口方法
        if (is_array($param)) {
            $rs = call_user_func_array(array(
                $model,
                $path[$i + 1]
            ), $param);
        }

        // 返回结果,如果不是json数据，则转换
        if (! ! $return = json_decode($rs)) {
            return $rs;
        } else {
            return json_encode($rs);
        }
    }
}
