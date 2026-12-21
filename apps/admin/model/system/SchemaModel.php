<?php
/**
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 * @date 2026年12月15日
 *  数据库结构版本：账本 ay_config.schema_version 与 script/ 升级脚本执行器
 */
namespace app\admin\model\system;

use core\basic\Config;
use core\basic\Model;
use core\database\Sqlite;
use core\database\Pdo;
use core\database\Mysqli;
use core\log\LogError;
use app\admin\controller\system\DatabaseController;

class SchemaModel extends Model
{

    private $writing = false;

    // 账本版本，没有记录时为 0；直接查库，不经配置缓存
    public function version()
    {
        $row = $this->ledgerRow();
        if (! $row) {
            return '0';
        }
        return (string) $row[0];
    }

    // 当前数据库类型下版本高于账本的脚本，按版本升序，版本 => 绝对路径
    public function pending()
    {
        $current = $this->version();
        $scripts = array();
        $files = glob($this->scriptDir() . '/' . get_db_type() . '-*-update.sql') ?: array();
        foreach ($this->sortSqlsByVersion($files) as $file) {
            $version = $this->scriptVersion(basename($file));
            if ($version !== '' && version_compare($version, $current, '>')) {
                $scripts[$version] = $file;
            }
        }
        return $scripts;
    }

    /**
     * 备份后按版本逐个执行待更新脚本，失败即停止
     *
     * @return array ok 是否全部成功；msg 可直接展示的结果，只含脚本名与错误编号
     */
    public function run()
    {
        if (! $scripts = $this->pending()) {
            return array('ok' => true, 'msg' => '数据库已是最新结构！');
        }
        @set_time_limit(0);
        $this->commit();
        if (! $this->backup()) {
            $id = LogError::write('SCHEMA', '升级前备份数据库失败，未执行任何脚本', __FILE__, __LINE__, array());
            return array('ok' => false, 'msg' => '升级前备份数据库失败，未执行任何脚本，错误编号：' . $id);
        }
        $done = array();
        foreach ($scripts as $version => $file) {
            if (version_compare($version, $this->version(), '<=')) {
                continue;
            }
            $name = basename($file);
            $sql = @file_get_contents($file);
            if ($sql === false) {
                $error = array(0, '读取脚本失败', '');
            } else {
                $error = $this->execute($version, $this->statements($sql));
            }
            if ($error) {
                $message = '脚本 ' . $name . ($error[0] ? ' 第 ' . $error[0] . ' 条语句' : '') . ' 执行失败：' . $error[1];
                if ($error[2] !== '') {
                    $message .= ' 语句：' . mb_substr($error[2], 0, 1000, 'UTF-8');
                }
                $id = LogError::write('SCHEMA', $message, $file, $error[0], array());
                return array('ok' => false, 'msg' => '数据库脚本 ' . $name . ' 执行失败，错误编号：' . $id);
            }
            $done[] = $name;
        }
        return array('ok' => true, 'msg' => '数据库更新成功：' . implode('、', $done));
    }

    protected function scriptDir()
    {
        return ROOT_PATH . '/script';
    }

    private function scriptVersion($name)
    {
        return preg_match('/^[a-z]+-([\d\.]+)-update\.sql$/i', $name, $matches) ? $matches[1] : '';
    }

    private function backup()
    {
        $db = new DatabaseController();
        if (get_db_type() == 'sqlite') {
            return $db->backupSqliteDB(date('YmdHis') . '_' . basename(Config::get('database.dbname')), '/backup/upgrade/');
        }
        return $db->backupDB();
    }

    // 语句、写账本与提交在同一个软失败窗口内；窗口内不得调用 error()、json() 等退出请求的函数，否则 SQLite 驱动析构时会提交执行了一半的脚本
    private function execute($version, array $statements)
    {
        if (! $statements) {
            return array(0, '脚本没有可执行语句', '');
        }
        $error = array();
        $this->writing = true;
        Sqlite::setFailSoft(true);
        Pdo::setFailSoft(true);
        Mysqli::setFailSoft(true);
        try {
            foreach ($statements as $index => $statement) {
                $this->release($this->query($statement, 'master'));
                if ($this->failed()) {
                    $error = array($index + 1, $this->failMessage(), $statement);
                    break;
                }
            }
            if (! $error) {
                $this->saveVersion($version);
                if ($this->failed()) {
                    $error = array(0, '写入账本失败：' . $this->failMessage(), '');
                }
            }
            if (! $error) {
                $this->commit();
                if ($this->failed()) {
                    $error = array(0, '提交失败：' . $this->failMessage(), '');
                }
            }
            if ($error) {
                try {
                    $this->rollbackTransaction();
                } catch (\Throwable $rollback) {
                }
            }
        } catch (\Throwable $e) {
            try {
                $this->rollbackTransaction();
            } catch (\Throwable $rollback) {
                // 回滚失败也不能逃出软失败窗口，否则驱动析构会提交执行了一半的脚本
            }
            $error = array(0, get_class($e) . ': ' . $e->getMessage(), '');
        } finally {
            Sqlite::setFailSoft(false);
            Pdo::setFailSoft(false);
            Mysqli::setFailSoft(false);
            $this->writing = false;
        }
        return $error;
    }

    private function saveVersion($version)
    {
        $exists = $this->versionExists();
        if ($exists === null || $this->failed()) {
            return;
        }
        if ($exists) {
            parent::table('ay_config')->where("name='schema_version'")->update(array(
                'value' => $version
            ));
        } else {
            parent::table('ay_config')->insert(array(
                'name' => 'schema_version',
                'value' => $version,
                'type' => 2,
                'sorting' => 255,
                'description' => '数据库结构版本'
            ));
        }
    }

    private function versionExists()
    {
        $row = $this->ledgerRow();
        if ($row === null || $this->failed()) {
            return null;
        }
        return $row !== false;
    }

    private function ledgerRow()
    {
        $type = Config::get('database.type');
        // sqlite 驱动的 slave 与 master 是同一连接；pdo_sqlite 的 slave 是另开连接，写事务里读它会锁死
        if ($type == 'sqlite' || ($type == 'pdo_sqlite' && ! $this->writing)) {
            $channel = 'slave';
        } else {
            $channel = 'master';
        }
        $result = $this->query("SELECT value FROM ay_config WHERE name='schema_version' LIMIT 1", $channel);
        if ($result === false || $this->failed()) {
            return null;
        }
        if ($result instanceof \SQLite3Result) {
            $row = $result->fetchArray(SQLITE3_NUM);
            $result->finalize();
            return $row ? $row : false;
        }
        if ($result instanceof \PDOStatement) {
            $row = $result->fetch(\PDO::FETCH_NUM);
            return $row ? $row : false;
        }
        if ($result instanceof \mysqli_result) {
            $row = $result->fetch_row();
            $result->free();
            return $row ? $row : false;
        }
        return null;
    }

    private function release($result)
    {
        if ($result instanceof \mysqli_result) {
            $result->free();
        } elseif ($result instanceof \SQLite3Result) {
            $result->finalize();
        } elseif ($result instanceof \PDOStatement) {
            $result->closeCursor();
        }
    }

    private function failed()
    {
        return Sqlite::hadFailSoftError() || Pdo::hadFailSoftError() || Mysqli::hadFailSoftError();
    }

    private function failMessage()
    {
        return Sqlite::failSoftMessage() ?: (Pdo::failSoftMessage() ?: Mysqli::failSoftMessage());
    }

    // 按分号切分，跳过空片段与纯注释片段
    private function statements($sql)
    {
        $statements = array();
        foreach (explode(';', $sql) as $value) {
            $value = trim($value);
            if ($value !== '' && ! $this->isSqlBlank($value)) {
                $statements[] = $value;
            }
        }
        return $statements;
    }

    // 去掉 SQL 注释后是否只剩空白
    private function isSqlBlank($sql)
    {
        $stripped = preg_replace(array(
            '!/\*.*?\*/!s',
            '/^\s*(--|#).*$/m'
        ), '', $sql);
        if ($stripped === null) {
            return false; // 正则异常时按非空处理，交给驱动执行
        }
        return trim($stripped) === '';
    }

    // 按文件名版本段排序（/script/<db>-<version>-update.sql）；字符串序会把 3.2.10 排到 3.2.9 之前
    private function sortSqlsByVersion(array $sqls)
    {
        $version = function ($path) {
            return preg_match('/-([\w\.]+)-update\.sql$/i', $path, $matches) ? $matches[1] : '0';
        };
        usort($sqls, function ($a, $b) use ($version) {
            return version_compare($version($a), $version($b));
        });
        return $sqls;
    }
}
