<?php
/**
 * @copyright (C)2016-2099
 * @author pbootcms
 * @email support@pbootcms.com
 */
declare(strict_types=1);

use app\admin\model\system\RoleModel;
use app\admin\model\system\UserModel;
use PHPUnit\Framework\TestCase;

/**
 * @covers \app\admin\model\system\RoleModel
 * @covers \app\admin\model\system\UserModel
 * @preserveGlobalState disabled
 */
final class RoleUserSaveDiffTest extends TestCase
{
    /** @var string */
    private $sqliteFile = '';

    /** @var mysqli|null */
    private $mysql = null;

    /** @var string */
    private $mysqlDb = '';

    protected function tearDown(): void
    {
        $this->cleanupMysql();
        if (class_exists('core\\database\\Sqlite', false) && function_exists('db_reset_all_drivers')) {
            db_reset_all_drivers();
            gc_collect_cycles();
        }
        if ($this->sqliteFile !== '') {
            foreach (array('', '-journal', '-wal', '-shm') as $suffix) {
                @unlink($this->sqliteFile . $suffix);
            }
            $this->sqliteFile = '';
        }
    }

    public static function setCases(): array
    {
        return array(
            '新增' => array(array('A'), array('A', 'B')),
            '删除' => array(array('A', 'B'), array('A')),
            '部分重叠' => array(array('A', 'B'), array('B', 'C')),
            '完全不同' => array(array('A', 'B'), array('C', 'D')),
            '完全相同' => array(array('A', 'B'), array('A', 'B')),
            '清空' => array(array('A', 'B'), array()),
            '重复值' => array(array('A'), array('B', 'B', 'C', 'A', 'A')),
        );
    }

    public static function nonEmptyCases(): array
    {
        return array(
            '新增' => array(array('A'), array('A', 'B')),
            '删除' => array(array('A', 'B'), array('A')),
            '部分重叠' => array(array('A', 'B'), array('B', 'C')),
            '完全不同' => array(array('A', 'B'), array('C', 'D')),
            '完全相同' => array(array('A', 'B'), array('A', 'B')),
            '重复值' => array(array('A'), array('B', 'B', 'C', 'A', 'A')),
        );
    }

    /**
     * @dataProvider setCases
     */
    public function testModRoleSavesSubmittedAreaAndLevel(array $old, array $new): void
    {
        $this->boot();
        $this->seedRole('R102', $old, $old);

        $model = new RoleModel();
        $this->assertTrue((bool) $model->modRole('R102', $this->roleData(), $new, $new));

        $this->assertSame($this->expected($new), $this->values("SELECT acode FROM ay_role_area WHERE rcode='R102'"));
        $this->assertSame($this->expected($new), $this->values("SELECT level FROM ay_role_level WHERE rcode='R102'"));
    }

    /**
     * @dataProvider setCases
     */
    public function testModUserSavesSubmittedRoles(array $old, array $new): void
    {
        $this->boot();
        $this->seedUser('U1', $old);

        $model = new UserModel();
        $this->assertTrue((bool) $model->modUser('U1', $this->userData(), $new));

        $this->assertSame($this->expected($new), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='U1'"));
    }

    /**
     * @dataProvider nonEmptyCases
     */
    public function testModRoleNonEmptySetNeverEmptiesDuringSave(array $old, array $new): void
    {
        $this->boot();
        $this->seedRole('R102', $old, $old);
        $this->execSql("CREATE TRIGGER role_area_never_empty AFTER DELETE ON ay_role_area
            WHEN NOT EXISTS (SELECT 1 FROM ay_role_area WHERE rcode = OLD.rcode)
            BEGIN SELECT RAISE(ABORT, 'role_area_empty'); END;
            CREATE TRIGGER role_level_never_empty AFTER DELETE ON ay_role_level
            WHEN NOT EXISTS (SELECT 1 FROM ay_role_level WHERE rcode = OLD.rcode)
            BEGIN SELECT RAISE(ABORT, 'role_level_empty'); END;");

        $model = new RoleModel();
        \core\database\Sqlite::setFailSoft(true);
        $model->modRole('R102', $this->roleData(), $new, $new);
        $failed = \core\database\Sqlite::hadFailSoftError();
        \core\database\Sqlite::setFailSoft(false);

        $this->assertFalse($failed, '保存过程中角色区域或权限集合曾变空');
        $this->assertSame($this->expected($new), $this->values("SELECT acode FROM ay_role_area WHERE rcode='R102'"));
        $this->assertSame($this->expected($new), $this->values("SELECT level FROM ay_role_level WHERE rcode='R102'"));
    }

    /**
     * @dataProvider nonEmptyCases
     */
    public function testModUserNonEmptySetNeverEmptiesDuringSave(array $old, array $new): void
    {
        $this->boot();
        $this->seedUser('U1', $old);
        $this->execSql("CREATE TRIGGER user_role_never_empty AFTER DELETE ON ay_user_role
            WHEN NOT EXISTS (SELECT 1 FROM ay_user_role WHERE ucode = OLD.ucode)
            BEGIN SELECT RAISE(ABORT, 'user_role_empty'); END;");

        $model = new UserModel();
        \core\database\Sqlite::setFailSoft(true);
        $model->modUser('U1', $this->userData(), $new);
        $failed = \core\database\Sqlite::hadFailSoftError();
        \core\database\Sqlite::setFailSoft(false);

        $this->assertFalse($failed, '保存过程中用户角色曾变空');
        $this->assertSame($this->expected($new), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='U1'"));
    }

    public function testModRoleRenamesCodeAndSavesSet(): void
    {
        $this->boot();
        $this->seedRole('R102', array('A'), array('L1'));
        $this->execSql("INSERT INTO ay_user_role (ucode, rcode) VALUES ('U1', 'R102')");

        $model = new RoleModel();
        $data = $this->roleData(array('rcode' => 'R103'));
        $model->modRole('R102', $data, array('A', 'B'), array('L2'));

        $this->assertSame(array('A', 'B'), $this->values("SELECT acode FROM ay_role_area WHERE rcode='R103'"));
        $this->assertSame(array(), $this->values("SELECT acode FROM ay_role_area WHERE rcode='R102'"));
        $this->assertSame(array('L2'), $this->values("SELECT level FROM ay_role_level WHERE rcode='R103'"));
        $this->assertSame(array(), $this->values("SELECT level FROM ay_role_level WHERE rcode='R102'"));
        $this->assertSame(array('R103'), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='U1'"));
    }

    public function testSuperAdminRolesAreNotWritten(): void
    {
        $this->boot();
        $this->execSql("INSERT INTO ay_user (ucode, username, realname, status) VALUES ('10001', 'admin', 'admin', 1)");
        $this->execSql("INSERT INTO ay_user_role (ucode, rcode) VALUES ('10001', 'R101')");

        $model = new UserModel();
        $model->modUser('10001', $this->userData(), array('R102'));

        $this->assertSame(array('R101'), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='10001'"));
    }

    public function testModUserRenamesCodeAndSavesRoles(): void
    {
        $this->boot();
        $this->seedUser('U1', array('A', 'B'));
        $this->execSql("INSERT INTO ay_user (ucode, username, realname, status) VALUES ('10001', 'admin', 'admin', 1)");
        $this->execSql("INSERT INTO ay_user_role (ucode, rcode) VALUES ('10001', 'R101')");

        $model = new UserModel();
        $this->assertTrue((bool) $model->modUser('U1', $this->userData() + array('ucode' => 'U2'), array('B', 'C')));

        $this->assertSame(array('B', 'C'), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='U2'"));
        $this->assertSame(array(), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='U1'"));
        $this->assertSame(array('R101'), $this->values("SELECT rcode FROM ay_user_role WHERE ucode='10001'"));
    }

    public function testModRoleMissingCodeWritesNothing(): void
    {
        $this->boot();

        $model = new RoleModel();
        $this->assertFalse((bool) $model->modRole('R999', $this->roleData(), array('A'), array('L1')));

        $this->assertSame(array(), $this->values("SELECT acode FROM ay_role_area WHERE rcode='R999'"));
        $this->assertSame(array(), $this->values("SELECT level FROM ay_role_level WHERE rcode='R999'"));
    }

    public static function mysqlDrivers(): array
    {
        return array('mysqli' => array('mysqli'), 'pdo_mysql' => array('pdo_mysql'));
    }

    /**
     * @dataProvider mysqlDrivers
     */
    public function testModRoleSyncsWhenMysqlUpdateAffectsZeroRows(string $driver): void
    {
        $this->bootMysql($driver);
        $data = $this->roleData();
        $first = array('X', 'Y');
        $second = array('Y', 'Z');
        $ok = false;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $now = date('Y-m-d H:i:s');
            $this->mysqlExec("DELETE FROM ay_role_area WHERE rcode='R102'");
            $this->mysqlExec("DELETE FROM ay_role_level WHERE rcode='R102'");
            $this->mysqlExec("UPDATE ay_role SET name='role', description='', update_user='admin', update_time='" . $this->mysql->real_escape_string($now) . "' WHERE rcode='R102'");
            $this->mysqlExec("INSERT INTO ay_role_area (rcode, acode) VALUES ('R102', 'A'), ('R102', 'B')");
            $this->mysqlExec("INSERT INTO ay_role_level (rcode, level) VALUES ('R102', 'A'), ('R102', 'B')");
            db_reset_all_drivers();
            $model = new RoleModel();
            $result1 = $model->modRole('R102', $data, $first, $first);
            if (date('Y-m-d H:i:s') !== $now) {
                continue;
            }
            $this->assertTrue((bool) $result1);
            $this->assertSame($this->expected($first), $this->mysqlValues("SELECT acode FROM ay_role_area WHERE rcode='R102'"));
            $this->assertSame($this->expected($first), $this->mysqlValues("SELECT level FROM ay_role_level WHERE rcode='R102'"));
            $result2 = $model->modRole('R102', $data, $second, $second);
            if (date('Y-m-d H:i:s') !== $now) {
                continue;
            }
            $this->assertTrue((bool) $result2);
            $this->assertSame($this->expected($second), $this->mysqlValues("SELECT acode FROM ay_role_area WHERE rcode='R102'"));
            $this->assertSame($this->expected($second), $this->mysqlValues("SELECT level FROM ay_role_level WHERE rcode='R102'"));
            $ok = true;
            break;
        }
        if (! $ok) {
            $this->fail('未能在同一秒内完成两次保存');
        }
    }

    private function boot(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        if (! extension_loaded('sqlite3')) {
            $this->markTestSkipped('缺少 sqlite3 扩展');
        }
        require_once CORE_PATH . '/function/file.php';
        require_once CORE_PATH . '/basic/Basic.php';
        spl_autoload_register('core\\basic\\Basic::autoLoad');
        require_once TEST_ROOT . 'support/DatabaseTestSupport.php';
        require_once CORE_PATH . '/database/Sqlite.php';

        $rel = '/data/role_user_save_diff_' . getmypid() . '_' . bin2hex(random_bytes(3)) . '.db';
        $this->sqliteFile = ROOT_PATH . $rel;
        $this->execSql('CREATE TABLE ay_role (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            rcode TEXT NOT NULL,
            name TEXT NOT NULL DEFAULT \'\',
            description TEXT NOT NULL DEFAULT \'\',
            update_user TEXT NOT NULL DEFAULT \'\',
            update_time TEXT NOT NULL DEFAULT \'\'
        );
        CREATE TABLE ay_role_area (id INTEGER PRIMARY KEY AUTOINCREMENT, rcode TEXT NOT NULL, acode TEXT NOT NULL);
        CREATE TABLE ay_role_level (id INTEGER PRIMARY KEY AUTOINCREMENT, rcode TEXT NOT NULL, level TEXT NOT NULL);
        CREATE TABLE ay_user (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            ucode TEXT NOT NULL,
            username TEXT NOT NULL DEFAULT \'\',
            realname TEXT NOT NULL DEFAULT \'\',
            status INTEGER NOT NULL DEFAULT 1,
            update_user TEXT NOT NULL DEFAULT \'\'
        );
        CREATE TABLE ay_user_role (id INTEGER PRIMARY KEY AUTOINCREMENT, ucode TEXT NOT NULL, rcode TEXT NOT NULL);');

        db_set_database_config(array(
            'type' => 'sqlite',
            'dbname' => $rel,
            'prefix' => 'ay_'
        ));
        db_reset_all_drivers();
    }

    private function seedRole(string $rcode, array $acodes, array $levels): void
    {
        $this->execSql("INSERT INTO ay_role (rcode, name) VALUES ('$rcode', 'role')");
        foreach ($acodes as $acode) {
            $this->execSql("INSERT INTO ay_role_area (rcode, acode) VALUES ('$rcode', '$acode')");
        }
        foreach ($levels as $level) {
            $this->execSql("INSERT INTO ay_role_level (rcode, level) VALUES ('$rcode', '$level')");
        }
    }

    private function seedUser(string $ucode, array $rcodes): void
    {
        $this->execSql("INSERT INTO ay_user (ucode, username, realname) VALUES ('$ucode', 'user', 'user')");
        foreach ($rcodes as $rcode) {
            $this->execSql("INSERT INTO ay_user_role (ucode, rcode) VALUES ('$ucode', '$rcode')");
        }
    }

    private function roleData(array $extra = array()): array
    {
        return array_merge(array(
            'name' => 'role',
            'description' => '',
            'update_user' => 'admin'
        ), $extra);
    }

    private function userData(): array
    {
        return array(
            'username' => 'user',
            'realname' => 'user',
            'status' => 1,
            'update_user' => 'admin'
        );
    }

    private function expected(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values);
        return $values;
    }

    private function execSql(string $sql): void
    {
        $db = new SQLite3($this->sqliteFile);
        $db->busyTimeout(5000);
        $this->assertTrue($db->exec($sql), $db->lastErrorMsg());
        $db->close();
    }

    private function values(string $sql): array
    {
        db_commit_sqlite();
        $db = new SQLite3($this->sqliteFile);
        $db->busyTimeout(5000);
        $result = $db->query($sql);
        $values = array();
        while ($result && $row = $result->fetchArray(SQLITE3_NUM)) {
            $values[] = (string) $row[0];
        }
        $db->close();
        sort($values);
        return $values;
    }

    private function bootMysql(string $driver): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        if (! extension_loaded('mysqli') || ! extension_loaded($driver)) {
            $this->markTestSkipped('缺少 mysqli 或 ' . $driver . ' 扩展');
        }
        $c = $this->mysqlConfig();
        if ($c === null) {
            $this->markTestSkipped('设置 PBOOT_TEST_MYSQL_URL，或让 config/database.php 指向库名含 test 或 init 的 MySQL 测试库');
        }
        require_once CORE_PATH . '/function/file.php';
        require_once CORE_PATH . '/basic/Basic.php';
        spl_autoload_register('core\\basic\\Basic::autoLoad');
        require_once TEST_ROOT . 'support/DatabaseTestSupport.php';

        $suffix = '_rsd' . bin2hex(random_bytes(4));
        $db = substr($c['dbname'], 0, 64 - strlen($suffix)) . $suffix;
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($c['host'], $c['user'], $c['passwd'], '', $c['port']);
        if ($conn->connect_errno || ! $conn->query('CREATE DATABASE `' . $db . '` DEFAULT CHARSET utf8')) {
            $this->markTestSkipped('无法连接 MySQL 或新建临时库');
        }
        $this->mysql = $conn;
        $this->mysqlDb = $db;
        register_shutdown_function(function () {
            $this->cleanupMysql();
        });
        $conn->select_db($db);
        $conn->set_charset('utf8');
        $this->mysqlExec('CREATE TABLE ay_role (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            rcode VARCHAR(20) NOT NULL,
            name VARCHAR(30) NOT NULL,
            description VARCHAR(50) NOT NULL,
            update_user VARCHAR(30) NOT NULL,
            update_time DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
        CREATE TABLE ay_role_area (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            rcode VARCHAR(20) NOT NULL,
            acode VARCHAR(20) NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8;
        CREATE TABLE ay_role_level (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            rcode VARCHAR(20) NOT NULL,
            level VARCHAR(50) NOT NULL,
            PRIMARY KEY (id)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8;');
        $this->mysqlExec("INSERT INTO ay_role (rcode, name, description, update_user, update_time) VALUES ('R102', 'role', '', 'admin', '2017-01-01 00:00:00')");

        db_set_database_config(array(
            'type' => $driver,
            'host' => $c['host'],
            'user' => $c['user'],
            'passwd' => $c['passwd'],
            'port' => $c['port'],
            'dbname' => $db,
            'prefix' => 'ay_',
            'charset' => 'utf8'
        ));
        db_reset_all_drivers();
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

    private function mysqlExec(string $sql): void
    {
        $this->assertTrue($this->mysql->multi_query($sql), $this->mysql->error);
        do {
            if ($result = $this->mysql->store_result()) {
                $result->free();
            }
        } while ($this->mysql->more_results() && $this->mysql->next_result());
        $this->assertSame(0, $this->mysql->errno, $this->mysql->error);
    }

    private function mysqlValues(string $sql): array
    {
        $result = $this->mysql->query($sql);
        $this->assertNotFalse($result, $this->mysql->error);
        $values = array();
        while ($row = $result->fetch_row()) {
            $values[] = (string) $row[0];
        }
        $result->free();
        sort($values);
        return $values;
    }

    private function cleanupMysql(): void
    {
        if (! $this->mysql) {
            return;
        }
        $this->mysql->query('DROP DATABASE IF EXISTS `' . $this->mysqlDb . '`');
        $this->mysql->close();
        $this->mysql = null;
        $this->mysqlDb = '';
    }
}
