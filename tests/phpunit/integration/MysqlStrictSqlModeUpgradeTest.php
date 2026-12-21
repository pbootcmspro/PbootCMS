<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 严格 sql_mode 下执行 mysql-3.3.0 升级脚本（#421）：会话先是严格模式，ay_menu 含零值日期，
 * 脚本第一条把会话改为 NO_ENGINE_SUBSTITUTION，两条 MODIFY 仍须成功，两列变为 varchar(255)。
 *
 * 临时库由 static/backup/sql/pbootcms.sql 建表。MySQL 用例优先用 PBOOT_TEST_MYSQL_URL，否则用 config/database.php，
 * 库名须含 test 或 init，账号能建删同前缀的临时库；不满足时 SKIP。
 *
 * @preserveGlobalState disabled
 */
final class MysqlStrictSqlModeUpgradeTest extends TestCase
{
    /** @var mysqli|null */
    private $mysql;

    /** @var string */
    private $mysqlDb = '';

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
    }

    protected function tearDown(): void
    {
        $this->cleanup();
    }

    public function testUpgradeScriptSucceedsUnderStrictSessionWithZeroDates(): void
    {
        $conn = $this->boot();

        $this->execSql($conn, "ALTER TABLE ay_menu MODIFY url varchar(100) NOT NULL COMMENT '菜单地址'");
        $this->execSql($conn, "ALTER TABLE ay_role_level MODIFY level varchar(50) NOT NULL COMMENT '权限地址'");

        $this->execSql($conn, "SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
        $this->execSql($conn, "UPDATE ay_menu SET create_time = '0000-00-00 00:00:00' WHERE mcode IN ('M101', 'M102', 'M111')");

        $this->assertSame('3', $this->scalar($conn, "SELECT COUNT(*) FROM ay_menu WHERE create_time = '0000-00-00 00:00:00'"));

        $this->execSql($conn, "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
        $mode = $this->scalar($conn, 'SELECT @@SESSION.sql_mode');
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $mode);
        $this->assertStringContainsString('NO_ZERO_DATE', $mode);

        foreach ($this->scriptStatements() as $sql) {
            $this->execSql($conn, $sql);
        }

        $this->assertSame('255', $this->scalar($conn, "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ay_menu' AND COLUMN_NAME='url'"));
        $this->assertSame('255', $this->scalar($conn, "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ay_role_level' AND COLUMN_NAME='level'"));
    }

    private function scriptStatements(): array
    {
        $sql = file_get_contents(ROOT_PATH . 'script/mysql-3.3.0-update.sql');
        $this->assertIsString($sql);
        $statements = array();
        foreach (explode(';', $sql) as $piece) {
            $code = trim((string) preg_replace('/^\s*--.*$/m', '', $piece));
            if ($code !== '') {
                $statements[] = $code;
            }
        }
        return $statements;
    }

    private function execSql(mysqli $conn, string $sql): void
    {
        $this->assertTrue((bool) $conn->query($sql), $conn->error . ' | ' . $sql);
    }

    private function scalar(mysqli $conn, string $sql): string
    {
        $rs = $conn->query($sql);
        $this->assertInstanceOf('mysqli_result', $rs, $conn->error . ' | ' . $sql);
        $row = $rs->fetch_row();
        $rs->free();
        return (string) $row[0];
    }

    private function boot(): mysqli
    {
        if (! extension_loaded('mysqli')) {
            $this->markTestSkipped('缺少 mysqli 扩展');
        }
        $c = $this->mysqlConfig();
        if ($c === null) {
            $this->markTestSkipped('设置 PBOOT_TEST_MYSQL_URL，或让 config/database.php 指向库名含 test 或 init 的 MySQL 测试库');
        }

        mysqli_report(MYSQLI_REPORT_OFF);
        $suffix = '_ss' . bin2hex(random_bytes(4));
        $db = substr($c['dbname'], 0, 64 - strlen($suffix)) . $suffix;
        $conn = @new mysqli($c['host'], $c['user'], $c['passwd'], '', $c['port']);
        if ($conn->connect_errno || ! $conn->query('CREATE DATABASE `' . $db . '` DEFAULT CHARSET utf8')) {
            $this->markTestSkipped('无法连接 MySQL 或新建临时库');
        }
        $this->mysql = $conn;
        $this->mysqlDb = $db;
        $conn->select_db($db);
        $conn->set_charset('utf8');

        $this->assertTrue($conn->multi_query((string) file_get_contents(ROOT_PATH . 'static/backup/sql/pbootcms.sql')), $conn->error);
        do {
            if ($result = $conn->store_result()) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
        $this->assertSame(0, $conn->errno, $conn->error);

        return $conn;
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

    private function cleanup(): void
    {
        if ($this->mysql) {
            $this->mysql->query('DROP DATABASE IF EXISTS `' . $this->mysqlDb . '`');
            $this->mysql->close();
            $this->mysql = null;
        }
    }
}
