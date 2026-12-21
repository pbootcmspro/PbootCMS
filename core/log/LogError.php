<?php
/**
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @date 2026年12月14日
 *  错误专用文本日志驱动（不依赖数据库，归档到 data/log/error/Y/Ym/Ymd.log）
 */
namespace core\log;

class LogError
{

    private static $writing = false;

    /**
     * 写入一条错误，返回日志中的编号；当天已记录过的相同错误返回首次的编号
     *
     * @param string $level 错误级别
     * @param string $message 错误消息
     * @param string $file 出错文件
     * @param int $line 出错行号
     * @param array $frames 调用栈，debug_backtrace() 或异常的 getTrace()
     * @return string
     */
    public static function write($level, $message, $file, $line, array $frames)
    {
        $time = time();
        $id = self::newId($time);
        $text = self::formatLine($time, $id, $level, $message, $file, $line, $frames);
        $logged = false;
        // 写入中途超时或内存耗尽时会再次进入，此时文件锁还没释放，再去加锁会一直等待自己
        if (! self::$writing && defined('DOC_PATH') && defined('DATA_DIR') && function_exists('check_dir')) {
            $dir = DOC_PATH . DATA_DIR . '/log/error/' . date('Y/Ym', $time);
            if (check_dir($dir, true)) {
                self::$writing = true;
                $logged = self::appendOnce($dir . '/' . date('Ymd', $time) . '.log', $id, $text);
                self::$writing = false;
            }
        }
        if ($logged === false) {
            @error_log('[PbootCMS][error] ' . $text);
            return $id;
        }
        return $logged;
    }

    // 列序：时间、编号、级别、文件:行号、消息、调用栈；后台读取日志时按此解析，改动须同步
    private static function formatLine($time, $id, $level, $message, $file, $line, array $frames)
    {
        $fields = array(
            date('Y-m-d H:i:s', $time),
            $id,
            $level,
            $file . ':' . $line,
            $message,
            self::formatTrace($frames)
        );
        $clean = array();
        foreach ($fields as $field) {
            $clean[] = str_replace(array("\r", "\n", "\t"), ' ', trim((string) $field));
        }
        return implode("\t", $clean) . PHP_EOL;
    }

    private static function formatTrace(array $frames)
    {
        if (! $frames) {
            return '-';
        }
        $parts = array();
        $index = 0;
        // 限制层数，避免深层递归写出数MB的日志行或再次耗尽内存
        foreach (array_slice($frames, 0, 10) as $frame) {
            $file = isset($frame['file']) ? $frame['file'] : '[internal]';
            $line = isset($frame['line']) ? $frame['line'] : 0;
            $class = isset($frame['class']) ? $frame['class'] : '';
            $type = isset($frame['type']) ? $frame['type'] : '';
            $function = isset($frame['function']) ? $frame['function'] : '';
            $parts[] = '#' . $index . ' ' . $file . '(' . $line . '): ' . $class . $type . $function . '()';
            $index ++;
        }
        return implode(' | ', $parts);
    }

    // 前8位是日期，可直接定位到当天的日志文件
    private static function newId($time)
    {
        try {
            $hex = bin2hex(random_bytes(3));
        } catch (\Throwable $e) {
            $hex = substr(md5(uniqid('', true)), 0, 6);
        }
        return date('YmdHis', $time) . '-' . $hex;
    }

    // 级别、位置和消息都相同的错误只写一次，返回日志中的编号，写入失败返回false
    private static function appendOnce($path, $id, $content)
    {
        $fp = @fopen($path, 'c+b');
        if (! $fp) {
            return false;
        }
        if (! flock($fp, LOCK_EX)) {
            fclose($fp);
            return false;
        }
        if (@fseek($fp, 0, SEEK_END) !== 0) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return false;
        }
        $start = @ftell($fp);
        if ($start === false) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return false;
        }
        // 只查文件末尾2MB，避免文件很大时每次出错都读完整个文件
        fseek($fp, max(0, $start - 2097152));
        $same = "\t" . implode("\t", array_slice(explode("\t", $content), 2, 3)) . "\t";
        while (($row = fgets($fp)) !== false) {
            $pos = strpos($row, $same);
            if ($pos !== false && $pos >= strlen($id)) {
                flock($fp, LOCK_UN);
                fclose($fp);
                return substr($row, $pos - strlen($id), strlen($id));
            }
        }
        fseek($fp, $start);
        $length = strlen($content);
        $written = 0;
        while ($written < $length) {
            $result = fwrite($fp, substr($content, $written));
            if ($result === false || $result === 0) {
                break;
            }
            $written += $result;
        }
        $flushed = $written === $length && fflush($fp);
        if (! $flushed) {
            @ftruncate($fp, $start);
            @fflush($fp);
        }
        flock($fp, LOCK_UN);
        fclose($fp);
        return $flushed ? $id : false;
    }
}
