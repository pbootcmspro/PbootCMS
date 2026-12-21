<?php

declare(strict_types=1);

use app\admin\model\system\SchemaModel;
use PHPUnit\Framework\TestCase;

/**
 * 数据库结构版本账本与升级脚本执行器（#416）：按账本列出待执行脚本，备份后逐个执行，
 * 失败停在出错的脚本并可重试，备份失败时不执行任何脚本，保留脚本在种子上可重复执行。
 *
 * SQLite 用例在 data/ 下建临时库。MySQL 用例优先用 PBOOT_TEST_MYSQL_URL，否则用 config/database.php，
 * 库名都须含 test 或 init，账号能建删同前缀的临时库；不满足时 SKIP。
 *
 * @covers \app\admin\model\system\SchemaModel
 * @preserveGlobalState disabled
 */
final class SchemaModelTest extends TestCase
{
    /** @var string */
    private $driver = '';

    /** @var string */
    private $docPath = '';

    /** @var string */
    private $sqliteFile = '';

    /** @var mysqli|null */
    private $mysql;

    /** @var string */
    private $mysqlDb = '';

    protected function tearDown(): void
    {
        $this->cleanup();
    }

    public static function drivers(): array
    {
        return array(
            'sqlite' => array('sqlite'),
            'pdo_sqlite' => array('pdo_sqlite'),
            'mysqli' => array('mysqli'),
            'pdo_mysql' => array('pdo_mysql'),
        );
    }

    public static function mysqlDrivers(): array
    {
        return array('mysqli' => array('mysqli'), 'pdo_mysql' => array('pdo_mysql'));
    }

    /**
     * @dataProvider drivers
     */
    public function testPendingFiltersByDatabaseTypeAndLedger(string $driver): void
    {
        $schema = $this->boot($driver);
        $db = $this->dbType();
        $other = $db == 'mysql' ? 'sqlite' : 'mysql';
        $this->script($db . '-3.2.10-update.sql', 'SELECT 1');
        $this->script($db . '-3.2.9-update.sql', 'SELECT 1');
        $this->script($other . '-3.2.11-update.sql', 'SELECT 1');

        $this->assertSame('0', $schema->version(), '没有账本时按 0 处理');
        $this->assertSame(array('3.2.9', '3.2.10'), array_keys($schema->pending()));

        $this->exec("INSERT INTO ay_config (name,value,type,sorting,description) VALUES ('schema_version','3.2.9','2',255,'数据库结构版本')");
        $this->assertSame(array('3.2.10'), array_keys($schema->pending()));
    }

    /**
     * @dataProvider drivers
     */
    public function testFailureStopsAtScriptAndRetrySucceeds(string $driver): void
    {
        $schema = $this->boot($driver);
        $db = $this->dbType();
        $this->script($db . '-3.2.27-update.sql', "CREATE TABLE ay_probe (v VARCHAR(10) NOT NULL);\nINSERT INTO ay_probe (v) VALUES ('a')");
        $this->script($db . '-3.2.28-update.sql', "-- 说明\nINSERT INTO ay_probe (v) VALUES ('b');\nINSERT INTO ay_nope (v) VALUES ('c')");

        $rs = $schema->run();
        $this->assertFalse($rs['ok']);
        $this->assertSame(1, preg_match('/^数据库脚本 ' . $db . '-3\.2\.28-update\.sql 执行失败，错误编号：(\d{14}-[0-9a-f]{6})$/u', $rs['msg'], $m), $rs['msg']);
        $this->assertStringNotContainsString('ay_nope', $rs['msg'], '驱动错误只进日志');
        $line = $this->errorLogLine($m[1]);
        $this->assertStringContainsString($db . '-3.2.28-update.sql 第 2 条语句 执行失败', $line);
        $this->assertStringContainsString('ay_nope', $line, '日志含完整的驱动错误');
        $this->assertSame('3.2.27', $this->ledger(), '账本停在失败脚本之前');
        $this->assertSame($this->isSqlite() ? array('a') : array('a', 'b'), $this->column('SELECT v FROM ay_probe ORDER BY v'), 'SQLite 回滚失败脚本的全部改动');
        $this->assertCount(1, $this->backups());

        $this->script($db . '-3.2.28-update.sql', "INSERT INTO ay_probe (v) VALUES ('c')");
        $rs = $schema->run();
        $this->assertTrue($rs['ok'], $rs['msg']);
        $this->assertSame('3.2.28', $this->ledger());
        $this->assertContains('c', $this->column('SELECT v FROM ay_probe'));
        $this->assertSame(array(), $schema->pending());

        $backups = count($this->backups());
        $this->assertTrue($schema->run()['ok']);
        $this->assertCount($backups, $this->backups(), '没有待执行脚本时不备份');
        $this->assertSame(array('a', 'c'), array_values(array_diff($this->column('SELECT v FROM ay_probe ORDER BY v'), array('b'))), '已执行的脚本不重跑');
    }

    /**
     * @dataProvider drivers
     */
    public function testBlankScriptDoesNotAdvanceLedger(string $driver): void
    {
        $schema = $this->boot($driver);
        $db = $this->dbType();
        $this->script($db . '-3.2.27-update.sql', "-- 只有注释\n");
        $this->script($db . '-3.2.28-update.sql', 'CREATE TABLE ay_probe (v VARCHAR(10) NOT NULL)');

        $rs = $schema->run();
        $this->assertFalse($rs['ok']);
        $this->assertStringContainsString($db . '-3.2.27-update.sql', $rs['msg']);
        $this->assertSame('0', $this->ledger());
        $this->assertFalse($this->tableExists('ay_probe'));
    }

    /**
     * @dataProvider drivers
     */
    public function testBackupFailureRunsNoScript(string $driver): void
    {
        $schema = $this->boot($driver);
        $this->script($this->dbType() . '-3.2.27-update.sql', 'CREATE TABLE ay_probe (v VARCHAR(10) NOT NULL)');
        file_put_contents($this->docPath . '/data/backup', 'not a directory');

        $rs = $schema->run();
        $this->assertFalse($rs['ok']);
        $this->assertStringContainsString('备份数据库失败，未执行任何脚本', $rs['msg']);
        $this->assertSame('0', $this->ledger());
        $this->assertFalse($this->tableExists('ay_probe'));
    }

    /**
     * @dataProvider drivers
     */
    public function testSelectStatementsReleaseResultSet(string $driver): void
    {
        $schema = $this->boot($driver);
        $this->script($this->dbType() . '-3.2.27-update.sql', "SELECT 1;\nSELECT 1");
        $rs = $schema->run();
        $this->assertTrue($rs['ok'], $rs['msg']);
        $this->assertSame('3.2.27', $this->ledger());
    }

    /**
     * @dataProvider mysqlDrivers
     */
    public function testDdlInsideConfiguredTransaction(string $driver): void
    {
        $schema = $this->boot($driver, true);
        $this->script('mysql-3.2.27-update.sql', "CREATE TABLE ay_probe (v VARCHAR(10) NOT NULL) ENGINE=InnoDB;\nINSERT INTO ay_probe (v) VALUES ('a');\nALTER TABLE ay_probe ADD COLUMN w INT NULL;\nINSERT INTO ay_probe (v, w) VALUES ('b', 1)");

        $rs = $schema->run();
        $this->assertTrue($rs['ok'], $rs['msg']);
        $this->assertSame('3.2.27', $this->ledger());
        $this->assertSame(array('a', 'b'), $this->column('SELECT v FROM ay_probe ORDER BY v'));
    }

    /**
     * 漏跑过保留脚本的站点执行后结构与新装一致，缺失的前台列表强制索引被补齐，脚本连续执行两次不报错
     *
     * @dataProvider drivers
     */
    public function testShippedScriptsRunTwiceOnSeed(string $driver): void
    {
        $schema = $this->boot($driver, false, true);
        $latest = '0';
        foreach (glob(ROOT_PATH . 'script/' . $this->dbType() . '-*-update.sql') as $file) {
            preg_match('/-([\d\.]+)-update\.sql$/', $file, $m);
            $latest = version_compare($m[1], $latest, '>') ? $m[1] : $latest;
        }
        $this->assertSame($latest, $this->ledger(), '种子的账本等于最大脚本版本');
        $this->assertSame(array(), $schema->pending(), '全新安装没有待执行脚本');

        if ($this->isSqlite()) {
            $this->exec('DROP INDEX IF EXISTS ay_content_title_index');
            $this->exec('CREATE UNIQUE INDEX ay_content_unique ON ay_content (id, title)');
            foreach (array('ay_content_ext_contentid', 'ay_content_sort_scode', 'ay_model_mcode') as $index) {
                $this->exec('DROP INDEX ' . $index);
            }
        } else {
            if (in_array('ay_content_title_index', $this->indexes(), true)) {
                $this->exec('ALTER TABLE ay_content DROP INDEX ay_content_title_index');
            }
            $this->exec('ALTER TABLE ay_content ADD UNIQUE KEY ay_content_unique (id, title(100))');
            $this->exec("ALTER TABLE ay_menu MODIFY url varchar(100) NOT NULL COMMENT '菜单地址'");
            $this->exec("ALTER TABLE ay_role_level MODIFY level varchar(50) NOT NULL COMMENT '权限地址'");
            $this->exec('ALTER TABLE ay_content_ext DROP INDEX ay_content_ext_contentid');
            // 列被外部工具改成 TEXT 时，不带前缀建索引会报 1170 中止升级
            $this->exec('ALTER TABLE ay_content_sort DROP INDEX ay_content_sort_scode, MODIFY scode text NOT NULL');
            $this->exec('ALTER TABLE ay_model DROP INDEX ay_model_mcode');
            $this->exec('INSERT INTO ay_model (mcode,name,type,urlname,listtpl,contenttpl,status,issystem,create_user,update_user,create_time,update_time) SELECT mcode,name,type,urlname,listtpl,contenttpl,status,issystem,create_user,update_user,create_time,update_time FROM ay_model ORDER BY id LIMIT 1');
        }
        for ($i = 0; $i < 2; $i++) {
            $this->exec("DELETE FROM ay_config WHERE name='schema_version'");
            $rs = $schema->run();
            $this->assertTrue($rs['ok'], $rs['msg']);
            $this->assertSame($latest, $this->ledger());
        }
        $this->assertContains('ay_content_title_index', $this->indexes());
        $this->assertNotContains('ay_content_unique', $this->indexes());
        $this->assertContains('ay_content_ext_contentid', $this->indexes('ay_content_ext'));
        $this->assertContains('ay_content_sort_scode', $this->indexes('ay_content_sort'));
        $this->assertContains('ay_model_mcode', $this->indexes('ay_model'));
        if (! $this->isSqlite()) {
            $this->assertSame(array('0'), $this->column("SELECT NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ay_content_sort' AND INDEX_NAME='ay_content_sort_scode'"), '栏目编码无重复时补建为唯一索引');
            $this->assertSame(array('1'), $this->column("SELECT NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ay_model' AND INDEX_NAME='ay_model_mcode'"), '模型编码有重复时退回普通索引');
            $this->assertSame(array('255'), $this->column("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ay_menu' AND COLUMN_NAME='url'"), '升级后 ay_menu.url 为 varchar(255)');
            $this->assertSame(array('255'), $this->column("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ay_role_level' AND COLUMN_NAME='level'"), '升级后 ay_role_level.level 为 varchar(255)');
        }
    }

    private function boot(string $driver, bool $transaction = false, bool $seed = false): SchemaModel
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        if (! extension_loaded($driver == 'sqlite' ? 'sqlite3' : $driver)) {
            $this->markTestSkipped('缺少 ' . $driver . ' 扩展');
        }
        $this->driver = $driver;
        $this->docPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot-schema-' . bin2hex(random_bytes(4));
        mkdir($this->docPath . '/data', 0777, true);
        mkdir($this->docPath . '/script');
        define('DOC_PATH', $this->docPath);
        define('DATA_DIR', '/data');
        require_once CORE_PATH . '/function/file.php';
        require_once CORE_PATH . '/basic/Basic.php';
        spl_autoload_register('core\\basic\\Basic::autoLoad');
        require_once TEST_ROOT . 'support/DatabaseTestSupport.php';

        if ($this->isSqlite()) {
            $rel = '/data/schema_model_' . getmypid() . '_' . bin2hex(random_bytes(3)) . '.db';
            $this->sqliteFile = ROOT_PATH . $rel;
            if ($seed) {
                copy(ROOT_PATH . 'data/pbootcms.db', $this->sqliteFile);
            }
            $config = array('type' => $driver, 'dbname' => $rel);
        } else {
            $config = $this->bootMysql($driver, $seed);
            $config['transaction'] = $transaction;
        }
        db_set_database_config($config);
        db_reset_all_drivers();
        if (! $seed) {
            $this->exec($this->isSqlite()
                ? 'CREATE TABLE ay_config (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name TEXT NOT NULL, value TEXT NOT NULL, type TEXT NOT NULL, sorting INTEGER NOT NULL, description TEXT NOT NULL)'
                : 'CREATE TABLE ay_config (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(30) NOT NULL, value VARCHAR(200) NOT NULL, type CHAR(1) NOT NULL, sorting INT UNSIGNED NOT NULL, description VARCHAR(30) NOT NULL, KEY ay_config_name (name)) ENGINE=InnoDB DEFAULT CHARSET=utf8');
        }
        $dir = $seed ? ROOT_PATH . 'script' : $this->docPath . '/script';
        return new class($dir) extends SchemaModel {
            private $dir;

            public function __construct($dir)
            {
                parent::__construct();
                $this->dir = $dir;
            }

            protected function scriptDir()
            {
                return $this->dir;
            }
        };
    }

    private function bootMysql(string $driver, bool $seed): array
    {
        $c = $this->mysqlConfig();
        if ($c === null || ! extension_loaded('mysqli')) {
            $this->markTestSkipped('设置 PBOOT_TEST_MYSQL_URL，或让 config/database.php 指向库名含 test 或 init 的 MySQL 测试库');
        }
        $suffix = '_sm' . bin2hex(random_bytes(4));
        $db = substr($c['dbname'], 0, 64 - strlen($suffix)) . $suffix;
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($c['host'], $c['user'], $c['passwd'], '', $c['port']);
        if ($conn->connect_errno || ! $conn->query('CREATE DATABASE `' . $db . '` DEFAULT CHARSET utf8')) {
            $this->markTestSkipped('无法连接 MySQL 或新建临时库');
        }
        $this->mysql = $conn;
        $this->mysqlDb = $db;
        register_shutdown_function(function () {
            $this->cleanup();
        });
        $conn->select_db($db);
        $conn->set_charset('utf8');
        if ($seed) {
            $this->assertTrue($conn->multi_query((string) file_get_contents(ROOT_PATH . 'static/backup/sql/pbootcms.sql')), $conn->error);
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->more_results() && $conn->next_result());
            $this->assertSame(0, $conn->errno, $conn->error);
        }
        return array(
            'type' => $driver,
            'host' => $c['host'],
            'user' => $c['user'],
            'passwd' => $c['passwd'],
            'port' => $c['port'],
            'dbname' => $db,
        );
    }

    private function mysqlConfig()
    {
        $url = getenv('PBOOT_TEST_MYSQL_URL');
        if (is_string($url) && trim($url) !== '') {
            $parts = parse_url(trim($url));
            $name = is_array($parts) && isset($parts['path']) ? ltrim($parts['path'], '/') : '';
            if (empty($parts['host']) || ! preg_match('/test|init/i', $name)) {
                return null;
            }
            return array(
                'host' => $parts['host'],
                'port' => isset($parts['port']) ? (int) $parts['port'] : 3306,
                'user' => isset($parts['user']) ? rawurldecode($parts['user']) : '',
                'passwd' => isset($parts['pass']) ? rawurldecode($parts['pass']) : '',
                'dbname' => $name,
            );
        }
        $cfg = require ROOT_PATH . 'config/database.php';
        $c = isset($cfg['database']) ? $cfg['database'] : array();
        if (! in_array($c['type'] ?? '', array('mysqli', 'pdo_mysql'), true) || ! preg_match('/test|init/i', (string) ($c['dbname'] ?? ''))) {
            return null;
        }
        return array(
            'host' => $c['host'] ?? '127.0.0.1',
            'port' => (int) ($c['port'] ?? 3306),
            'user' => $c['user'] ?? '',
            'passwd' => $c['passwd'] ?? '',
            'dbname' => (string) $c['dbname'],
        );
    }

    private function isSqlite(): bool
    {
        return $this->driver == 'sqlite' || $this->driver == 'pdo_sqlite';
    }

    private function dbType(): string
    {
        return $this->isSqlite() ? 'sqlite' : 'mysql';
    }

    private function script(string $name, string $sql): void
    {
        file_put_contents($this->docPath . '/script/' . $name, $sql);
    }

    // 用独立连接读写，确认改动已提交
    private function exec(string $sql): void
    {
        if ($this->isSqlite()) {
            $db = new SQLite3($this->sqliteFile);
            $this->assertTrue($db->exec($sql), $db->lastErrorMsg());
            $db->close();
        } else {
            $this->assertTrue($this->mysql->query($sql), $this->mysql->error);
        }
    }

    private function column(string $sql): array
    {
        $values = array();
        if ($this->isSqlite()) {
            $db = new SQLite3($this->sqliteFile);
            $result = $db->query($sql);
            while ($result && $row = $result->fetchArray(SQLITE3_NUM)) {
                $values[] = (string) $row[0];
            }
            $db->close();
        } else {
            $result = $this->mysql->query($sql);
            while ($result && $row = $result->fetch_row()) {
                $values[] = (string) $row[0];
            }
        }
        return $values;
    }

    private function ledger(): string
    {
        $values = $this->column("SELECT value FROM ay_config WHERE name='schema_version'");
        return $values ? $values[0] : '0';
    }

    private function tableExists(string $table): bool
    {
        return (bool) ($this->isSqlite()
            ? $this->column("SELECT name FROM sqlite_master WHERE type='table' AND name='$table'")
            : $this->column("SHOW TABLES LIKE '$table'"));
    }

    private function indexes(string $table = 'ay_content'): array
    {
        if ($this->isSqlite()) {
            return $this->column("SELECT name FROM sqlite_master WHERE type='index' AND tbl_name='$table'");
        }
        $names = array();
        $result = $this->mysql->query('SHOW INDEX FROM ' . $table);
        while ($result && $row = $result->fetch_assoc()) {
            $names[] = $row['Key_name'];
        }
        return array_values(array_unique($names));
    }

    private function backups(): array
    {
        return $this->isSqlite()
            ? (glob($this->docPath . '/data/backup/upgrade/*.db') ?: array())
            : (glob($this->docPath . '/data/backup/sql/*.sql') ?: array());
    }

    private function errorLogLine(string $id): string
    {
        foreach (glob($this->docPath . '/data/log/error/*/*/*.log') ?: array() as $file) {
            foreach (file($file) as $line) {
                if (strpos($line, $id) !== false) {
                    return $line;
                }
            }
        }
        $this->fail('错误日志中找不到编号 ' . $id);
    }

    private function cleanup(): void
    {
        if (class_exists('core\\database\\Sqlite', false) && function_exists('db_reset_all_drivers')) {
            db_reset_all_drivers();
            gc_collect_cycles();
        }
        if ($this->mysql) {
            $this->mysql->query('DROP DATABASE IF EXISTS `' . $this->mysqlDb . '`');
            $this->mysql->close();
            $this->mysql = null;
        }
        if ($this->sqliteFile !== '') {
            foreach (array('', '-journal', '-wal', '-shm') as $suffix) {
                @unlink($this->sqliteFile . $suffix);
            }
            $this->sqliteFile = '';
        }
        if ($this->docPath !== '') {
            $this->removeTree($this->docPath);
            $this->docPath = '';
        }
    }

    private function removeTree(string $path): void
    {
        if (is_dir($path) && ! is_link($path)) {
            foreach (scandir($path) as $item) {
                if ($item !== '.' && $item !== '..') {
                    $this->removeTree($path . DIRECTORY_SEPARATOR . $item);
                }
            }
            rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}
