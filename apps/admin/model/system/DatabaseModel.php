<?php
/**
 * @copyright (C)2016-2099 Hnaoyun Inc.
 * @author XingMeng
 * @email hnxsh@foxmail.com
 * @date 2017年11月19日
 *  数据库管理模型类,只兼容MySQL数据库
 */
namespace app\admin\model\system;

use core\basic\Model;

class DatabaseModel extends Model
{

    // 数据库表状态列表
    public function getList()
    {
        return parent::all('SHOW TABLE STATUS');
    }

    // 获取全部表
    public function getTables()
    {
        $result = parent::all('SHOW TABLES', 2);
        $tables = array();
        foreach ($result as $value) {
            $tables[] = $value[0];
        }
        return $tables;
    }

    // 获取一条数据
    public function getOne($table)
    {
        return parent::one("SELECT * FROM " . $table);
    }

    // 表的全部列（Field、Type、Key 等）
    public function columns($table)
    {
        return $this->all("SHOW COLUMNS FROM `$table`");
    }

    // 可按主键续取的单列主键名，没有时返回空串；只认整数与字符串类型，FLOAT 等与上一批末值比较不精确，会重复读行
    // 隐藏列（MySQL 8.0.23 起）不在 SELECT * 的结果里，取不到上一批末值，也不按它续取
    public function primaryKey(array $columns)
    {
        $keys = array();
        foreach ($columns as $column) {
            if ($column->Key == 'PRI') {
                $keys[] = $column;
            }
        }
        return count($keys) == 1 && stripos($keys[0]->Extra, 'INVISIBLE') === false
            && preg_match('/^((tiny|small|medium|big)?int|(var)?char|(var)?binary)\b/i', $keys[0]->Type) ? $keys[0]->Field : '';
    }

    // 下一批读多少行：在后续 $window 行内按实际长度累计到约 4MB，至少 1 行，没有剩余行时为 0
    // 不用 SHOW TABLE STATUS 的平均行长：MySQL 8 中表统计最多缓存一天，且平均值挡不住长短行混排
    public function batchSize($table, array $fields, $pk, $last, $offset, $window)
    {
        $length = array();
        foreach ($fields as $field) {
            $length[] = "IFNULL(LENGTH(`$field`),0)";
        }
        $rows = $this->all('SELECT ' . implode('+', $length) . " FROM `$table`" . $this->range($pk, $last, $offset, $window), MYSQLI_NUM);
        $size = 0;
        foreach ($rows as $n => $row) {
            $size += $row[0];
            if ($n > 0 && $size > 4194304) {
                return $n;
            }
        }
        return count($rows);
    }

    // 读取一批数据
    public function batch($table, $pk, $last, $offset, $limit)
    {
        return $this->all("SELECT * FROM `$table`" . $this->range($pk, $last, $offset, $limit), MYSQLI_ASSOC);
    }

    // 读取范围：有可续取的主键时从上一批最后一行往后取，否则按偏移取
    private function range($pk, $last, $offset, $limit)
    {
        if (! $pk) {
            return " LIMIT $offset,$limit";
        }
        return ($last === null ? '' : " WHERE `$pk`>'" . addslashes($last) . "'") . " ORDER BY `$pk` LIMIT $limit";
    }

    // 数据库表结构
    public function tableStru($table)
    {
        $sql = "DROP TABLE IF EXISTS `" . $table . '`;' . PHP_EOL;
        $result = parent::one('SHOW CREATE TABLE `' . $table . '`', MYSQLI_ASSOC);
        return $sql . $result['Create Table'] . ';' . PHP_EOL . PHP_EOL;
    }

    // 数据库表优化
    public function optimize($tables)
    {
        return parent::query("OPTIMIZE TABLE $tables");
    }

    // 数据库表修复
    public function repair($tables)
    {
        return parent::query("REPAIR TABLE $tables");
    }

    // 锁定数据库表
    public function lock($tablename, $op = "WRITE")
    {
        if (parent::query("lock tables " . $tablename . " " . $op)) {
            return true;
        } else {
            return false;
        }
    }

    // 解锁数据库标
    public function unlock()
    {
        if (parent::query("unlock tables")) {
            return true;
        } else {
            return false;
        }
    }
}