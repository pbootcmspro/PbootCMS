<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 * @date 2017年5月9日
 *  数据库管理,只支持MySQL
 */
namespace app\admin\controller\system;

use core\basic\Controller;
use app\admin\model\system\DatabaseModel;
use app\admin\model\system\SchemaModel;

class DatabaseController extends Controller
{

    private $model;

    private $dbauth;

    function __construct()
    {
        $this->model = new DatabaseModel();
        $this->dbauth = $this->config('database');
    }

    // 数据库管理
    public function index()
    {
        switch ($this->dbauth['type']) {
            case 'mysqli':
            case 'pdo_mysql':
                $this->assign('db', 'mysql');
                $this->assign('tables', $this->model->getList());
                break;
            case 'sqlite':
            case 'pdo_sqlite':
                $this->assign('db', 'sqlite');
                break;
            default:
                error('当前配置的数据库类型不支持在线管理！');
        }
        $this->display('system/database.html');
    }

    // 数据库修改
    public function mod()
    {
        $dbUrl = url('/admin/Database/index');
        if (! $_POST) {
            error('请使用正确方式提交！', $dbUrl);
        }
        
        $back = admin_stay_target($dbUrl);
        $submit = post('submit', 'letter', true);
        
        switch ($submit) {
            case 'yh':
                $tables = self::getTableList();
                if (! $tables)
                    alert_back('请选择数据表！');
                if ($this->model->optimize(implode(',', $tables))) {
                    // $this->log('优化数据库表成功！');
                    success('优化成功！', $back);
                } else {
                    // $this->log('优化数据库表失败！');
                    error('优化失败！', $back);
                }
                break;
            case 'xf':
                $tables = self::getTableList();
                if (! $tables)
                    alert_back('请选择数据表！');
                if ($this->model->repair(implode(',', $tables))) {
                    // $this->log('修复数据库表成功！');
                    success('修复成功！', $back);
                } else {
                    // $this->log('修复数据库表失败！');
                    error('修复失败！', $back);
                }
                break;
            case 'bf':
                $tables = self::getTableList();
                if (! $tables)
                    alert_back('请选择数据表！');
                if ($this->backupTable($tables)) {
                    $this->log('备份数据库表成功！');
                    success('备份表成功！', $back);
                } else {
                    $this->log('备份数据库表失败！');
                    error('备份失败，请检查备份目录的写入权限和磁盘空间！', $back);
                }
                break;
            case 'bfdb':
                if ($this->backupDB()) {
                    $this->log('备份数据库成功！');
                    success('备份数据库成功！', $back);
                } else {
                    $this->log('备份数据库失败！');
                    error('备份失败，请检查备份目录的写入权限和磁盘空间！', $back);
                }
                break;
            case 'bfsqlite':
                if ($this->backupSqliteDB()) {
                    $this->log('备份数据库成功！');
                    success('备份数据库成功！', $back);
                } else {
                    $this->log('备份数据库失败！');
                    error('备份失败！', $back);
                }
                break;
        }
    }

    // 执行待更新的数据库升级脚本（后台首页一键执行）
    public function schema()
    {
        $home = url('/admin/Index/home');
        if (! $_POST || session('ucode') != '10001') {
            error('请使用超级管理员账号从后台首页提交！', $home);
        }
        $schema = new SchemaModel();
        $rs = $schema->run();
        purge_runtime_cache(RUN_PATH, 'config');
        $this->log($rs['msg']);
        if ($rs['ok']) {
            success($rs['msg'], $home);
        } else {
            error($rs['msg'] . '，修正后请重试！', $home);
        }
    }

    // 备份数据表，每表一个文件
    public function backupTable($tables)
    {
        $backdir = date('YmdHis');
        foreach ($tables as $table) {
            if (! $this->dump($backdir . '/' . get_uniqid() . '_' . $backdir . '_' . $table . '.sql', array($table), $this->header())) {
                return false;
            }
        }
        return true;
    }

    // 备份整个数据库
    public function backupDB()
    {
        $filename = get_uniqid() . '_' . date('YmdHis') . '_' . $this->dbauth['dbname'] . '.sql';
        return $this->dump($filename, $this->model->getTables(), $this->header() . $this->dbSql());
    }

    // 逐批读取、逐批写入；任一步失败返回 false，不留下半成品
    private function dump($filename, array $tables, $head)
    {
        $base = DOC_PATH . DATA_DIR . '/backup/sql';
        $file = $base . '/' . $filename;
        $part = $file . '.part';
        // 内存耗尽、超时等致命错误时框架的退出处理会结束请求，下面的清理执行不到，开始前清掉一小时前留下的半成品
        foreach (array_merge(glob($base . '/*.part') ?: array(), glob($base . '/*/*.part') ?: array()) as $old) {
            if (filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }
        // 读取出错时驱动会直接结束请求，退出时删掉半成品
        register_shutdown_function(function () use ($part) {
            @unlink($part);
        });
        if (! check_dir(dirname($file), true) || ! ($fp = @fopen($part, 'wb'))) {
            return false;
        }
        // InnoDB 表在同一快照内读取，备份期间的写入不会造成漏行或重复行；快照只在可重复读下生效，不能依赖服务器默认的隔离级别
        // 代价：读过的表到 COMMIT 前都持有元数据锁，其间修改表结构（如后台改模型字段）要等备份结束
        $this->model->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'slave');
        $this->model->query('START TRANSACTION WITH CONSISTENT SNAPSHOT', 'slave');
        $ok = $this->put($fp, $head);
        foreach ($tables as $table) {
            if (! $ok) {
                break;
            }
            $columns = $this->model->columns($table);
            $fields = array();
            foreach ($columns as $column) {
                $fields[] = $column->Field;
            }
            $pk = $this->model->primaryKey($columns);
            $last = null;
            $offset = 0;
            $window = 10;
            $ok = $this->put($fp, $this->tableSql($table));
            while ($ok && $limit = $this->model->batchSize($table, $fields, $pk, $last, $offset, $window)) {
                if (! $rows = $this->model->batch($table, $pk, $last, $offset, $limit)) {
                    break;
                }
                $ok = $this->putRows($fp, $table, $rows);
                $offset += count($rows);
                if ($pk) { // 取不到主键值或没有前进时按失败停止，免得反复读同一批写满磁盘
                    $next = $rows[count($rows) - 1][$pk] ?? null;
                    $ok = $ok && $next !== null && $next !== $last;
                    $last = $next;
                }
                // 查长度的范围随实际批量翻倍，最多 2000 行，免得长正文每批被重复扫描
                $window = min(2000, max(10, 2 * count($rows)));
            }
            $ok = $ok && $this->put($fp, '-- --------------------------------------------------------' . PHP_EOL . PHP_EOL);
        }
        $this->model->query('COMMIT', 'slave');
        $ok = fclose($fp) && $ok;
        if ($ok && rename($part, $file)) {
            return true;
        }
        @unlink($part);
        return false;
    }

    private function put($fp, $text)
    {
        return fwrite($fp, $text) === strlen($text);
    }

    // 插入数据库备份基础信息
    private function header()
    {
        $sql = '-- Online Database Management SQL Dump' . PHP_EOL;
        $sql .= '-- 数据库名: ' . $this->dbauth['dbname'] . PHP_EOL;
        $sql .= '-- 生成日期: ' . date('Y-m-d H:i:s') . PHP_EOL;
        $sql .= '-- PHP 版本: ' . phpversion() . PHP_EOL . PHP_EOL;
        
        $sql .= 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";' . PHP_EOL;
        $sql .= 'SET time_zone = "+08:00";' . PHP_EOL;
        $sql .= 'SET NAMES ' . ($this->config('database.charset') ?: 'utf8') . ';' . PHP_EOL . PHP_EOL;
        
        $sql .= '-- --------------------------------------------------------' . PHP_EOL . PHP_EOL;
        return $sql;
    }

    // 数据库创建语句
    private function dbSql()
    {
        $sql = '';
        $sql .= "--" . PHP_EOL;
        $sql .= "-- 数据库名 `" . $this->dbauth['dbname'] . '`' . PHP_EOL;
        $sql .= "--" . PHP_EOL . PHP_EOL;
        
        // 如果数据库不存在则创建
        $sql .= "CREATE DATABASE IF NOT EXISTS `" . $this->dbauth['dbname'] . '` DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;' . PHP_EOL;
        // 选择数据库
        $sql .= "USE `" . $this->dbauth['dbname'] . "`;" . PHP_EOL . PHP_EOL;
        $sql .= '-- --------------------------------------------------------' . PHP_EOL . PHP_EOL;
        return $sql;
    }

    // 表结构语句
    private function tableSql($table)
    {
        $sql = '';
        $sql .= "--" . PHP_EOL;
        $sql .= "-- 表的结构 `" . $table . '`' . PHP_EOL;
        $sql .= "--" . PHP_EOL . PHP_EOL;
        
        $sql .= $this->model->tableStru($table); // 表创建语句
        return $sql;
    }

    // 写入一批数据，每条 INSERT 不超过约 1MB（单行更大时一行一条），避免超过 max_allowed_packet
    private function putRows($fp, $table, array $rows)
    {
        $head = 'INSERT INTO `' . $table . '` (`' . implode('`,`', array_keys($rows[0])) . '`) VALUES' . PHP_EOL;
        $values = '';
        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                if ($value === null) {
                    $row[$key] = 'NULL';
                } elseif (is_float($value)) { // PHP 8.1 起 pdo_mysql 返回原生浮点，转字符串会丢精度
                    $row[$key] = var_export($value, true);
                } else { // 换行也转义：用 mysql 客户端导入时，原样的 \r\n 会被改成 \n
                    $row[$key] = "'" . strtr(addslashes($value), array("\r" => '\r', "\n" => '\n', "\x1a" => '\Z')) . "'";
                }
            }
            $tuple = '(' . implode(',', $row) . ')';
            if ($values !== '' && strlen($values) + strlen($tuple) > 1048576) {
                if (! $this->put($fp, $head . $values . ';' . PHP_EOL)) {
                    return false;
                }
                $values = '';
            }
            $values .= ($values === '' ? '' : ',' . PHP_EOL) . $tuple;
        }
        return $this->put($fp, $head . $values . ';' . PHP_EOL . PHP_EOL);
    }

    // 获取并检查表名称
    private function getTableList()
    {
        $list = post('list');
        foreach ($list as $key => $value) {
            if (! preg_match('/^[\w]+$/', $value)) {
                unset($list[$key]);
            }
        }
        return $list;
    }

    // 备份SQLite数据库文件
    public function backupSqliteDB($filename = '', $backup_dir_suffix='/backup/sql/')
    {
        // 仅在 SQLite 类型时执行
        $type = isset($this->dbauth['type']) ? $this->dbauth['type'] : '';
        if ($type !== 'sqlite' && $type !== 'pdo_sqlite') {
            return false;
        }

        $source = ROOT_PATH . $this->dbauth['dbname'];
        if (! file_exists($source)) {
            return false;
        }

        // 备份目录，不存在时自动创建（递归创建多级目录）
        $backup_dir = DOC_PATH . DATA_DIR . $backup_dir_suffix;
        if (! check_dir($backup_dir, true)) {
            return false;
        }

        // 默认文件名规则与原逻辑保持一致
        if (! $filename) {
            $filename = get_uniqid() . '_' . date('YmdHis') . '.db';
        }

        return copy($source, $backup_dir . $filename);
    }

}