<?php

declare(strict_types=1);

use app\admin\controller\system\DatabaseController;
use PHPUnit\Framework\TestCase;

/**
 * MySQL 备份按原值分批导出（#415）：整库与单表备份恢复后逐表 CHECKSUM 一致，大表在受限内存下能备份，
 * 备份目录不可用时返回 false 且不留文件。
 *
 * 需要 config/database.php 指向库名含 test 或 init 的 MySQL 测试库，账号能建删同前缀的临时库；
 * 用例在临时库里建表，结束时删除临时库。不满足时 SKIP。
 *
 * @covers \app\admin\controller\system\DatabaseController
 * @preserveGlobalState disabled
 */
final class MysqlBackupRestoreTest extends TestCase
{
    /** @var mysqli|null */
    private $conn;

    /** @var string */
    private $db = '';

    /** @var string */
    private $docPath = '';

    protected function tearDown(): void
    {
        $this->cleanup();
    }

    public static function drivers(): array
    {
        return array('mysqli' => array('mysqli'), 'pdo_mysql' => array('pdo_mysql'));
    }

    /**
     * @dataProvider drivers
     */
    public function testBackupRestoresIdenticalData(string $driver): void
    {
        $controller = $this->boot($driver);
        $c = $this->conn;
        $c->query('CREATE TABLE ay_bk_pk (id INT PRIMARY KEY AUTO_INCREMENT, title VARCHAR(100) NULL, body MEDIUMTEXT NULL, score DOUBLE NULL) DEFAULT CHARSET=utf8mb4');
        $c->query('CREATE TABLE ay_bk_nopk (a VARCHAR(20) NULL, b TEXT NULL) DEFAULT CHARSET=utf8mb4');
        $c->query('CREATE TABLE ay_bk_str (code VARCHAR(20) PRIMARY KEY, v INT NULL) DEFAULT CHARSET=utf8mb4');
        $c->query('CREATE TABLE ay_bk_big (id BIGINT UNSIGNED PRIMARY KEY, v VARCHAR(10) NULL)');
        $c->query('CREATE TABLE ay_bk_float (k FLOAT PRIMARY KEY, v INT NULL)');
        $samples = array(
            array('&lt;script&gt;alert(1)&lt;/script&gt;', "C:\\new\\table 'q' \"d\" &amp; ;\r\n😀 \0 \x1a end", 0.1 + 0.2),
            array(null, '', null),
            array('普通标题', '<p>正文</p>', 1.0E+25),
        );
        $stmt = $c->prepare('INSERT INTO ay_bk_pk (title, body, score) VALUES (?, ?, ?)');
        for ($i = 0; $i < 25; $i++) { // 超过首批 10 行，覆盖按主键续取
            list($title, $body, $score) = $samples[$i % 3];
            $stmt->bind_param('ssd', $title, $body, $score);
            $stmt->execute();
            $c->query("INSERT INTO ay_bk_nopk VALUES ('n$i', " . ($i % 4 ? "'b\\\\$i'" : 'NULL') . ')');
            $c->query("INSERT INTO ay_bk_str VALUES ('" . array('9', '10', '100', 'a', 'B')[$i % 5] . "$i', $i)");
            // 10.1 存成 FLOAT 后大于 '10.1'，按主键续取会重复读到上一批最后一行
            $c->query("INSERT INTO ay_bk_float VALUES ($i.1, $i)");
        }
        // 第一批止于 2^53，按主键续取时 2^53+1 不能因按浮点数比较而漏掉
        for ($id = 9007199254740983; $id <= 9007199254740996; $id++) {
            $c->query("INSERT INTO ay_bk_big VALUES ($id, 'v$id')");
        }
        $tables = array('ay_bk_pk', 'ay_bk_nopk', 'ay_bk_str', 'ay_bk_big', 'ay_bk_float');
        $before = $this->checksums($tables);

        $this->assertTrue($controller->backupDB());
        $files = glob(DOC_PATH . '/data/backup/sql/*.sql');
        $this->assertCount(1, $files);
        $dump = (string) file_get_contents($files[0]);
        $this->assertStringContainsString('SET NAMES utf8mb4;', $dump);
        $this->assertStringNotContainsString("\r", $dump, '回车须转义，mysql 客户端导入时原样的 \\r\\n 会变成 \\n');
        $this->dropTables($tables);
        $this->restore($files[0]);
        $this->assertSame($before, $this->checksums($tables));
        $row = $c->query('SELECT title, body FROM ay_bk_pk WHERE id = 2')->fetch_row();
        $this->assertSame(array(null, ''), $row);
        $row = $c->query('SELECT title FROM ay_bk_pk WHERE id = 1')->fetch_row();
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $row[0]);

        $this->assertTrue($controller->backupTable(array('ay_bk_pk', 'ay_bk_nopk')));
        $files = glob(DOC_PATH . '/data/backup/sql/*/*.sql');
        $this->assertCount(2, $files);
        $this->dropTables(array('ay_bk_pk', 'ay_bk_nopk'));
        foreach ($files as $file) {
            $this->restore($file);
        }
        $this->assertSame($before, $this->checksums($tables));
        $this->assertSame(array(), $this->findParts());
    }

    /**
     * @dataProvider drivers
     */
    public function testLargeTableFitsInLimitedMemory(string $driver): void
    {
        $controller = $this->boot($driver);
        $this->conn->query('CREATE TABLE ay_bk_large (id INT PRIMARY KEY AUTO_INCREMENT, body MEDIUMTEXT) DEFAULT CHARSET=utf8mb4');
        for ($i = 0; $i < 10; $i++) { // 开头是短行，按前几行估算批大小会一次取过多长行
            $this->conn->query("INSERT INTO ay_bk_large (body) VALUES ('short $i')");
        }
        $body = str_repeat('0123456789abcdef', 32768);
        for ($i = 0; $i < 80; $i++) { // 每行 512KB，共 40MB；整表读入内存约需三倍以上
            $this->conn->query("INSERT INTO ay_bk_large (body) VALUES ('$i$body')");
        }
        $before = $this->checksums(array('ay_bk_large'));

        ini_set('memory_limit', (string) (memory_get_usage(true) + 48 * 1048576));
        $ok = $controller->backupDB();
        ini_set('memory_limit', '-1');

        $this->assertTrue($ok);
        $files = glob(DOC_PATH . '/data/backup/sql/*.sql');
        $this->assertCount(1, $files);
        $this->dropTables(array('ay_bk_large'));
        $this->restore($files[0]);
        $this->assertSame($before, $this->checksums(array('ay_bk_large')));
    }

    /**
     * @dataProvider drivers
     */
    public function testInvisiblePrimaryKeyFallsBackToOffset(string $driver): void
    {
        $controller = $this->boot($driver);
        // SHOW COLUMNS 列出隐藏主键，SELECT * 不返回它；按它续取时每批都会从表头重读
        if (! $this->conn->query('CREATE TABLE ay_bk_hidden (id INT PRIMARY KEY AUTO_INCREMENT INVISIBLE, v VARCHAR(10) NOT NULL)')) {
            $this->markTestSkipped('MySQL 低于 8.0.23，不支持隐藏列');
        }
        for ($i = 0; $i < 25; $i++) {
            $this->conn->query("INSERT INTO ay_bk_hidden (v) VALUES ('v$i')");
        }
        $sql = 'SELECT v FROM ay_bk_hidden ORDER BY v';
        $before = $this->conn->query($sql)->fetch_all();

        $this->assertTrue($controller->backupTable(array('ay_bk_hidden')));
        $files = glob(DOC_PATH . '/data/backup/sql/*/*.sql');
        $this->assertCount(1, $files);
        $this->dropTables(array('ay_bk_hidden'));
        $this->restore($files[0]);
        $this->assertSame($before, $this->conn->query($sql)->fetch_all());
    }

    public function testRemovesStalePartFiles(): void
    {
        $controller = $this->boot('mysqli');
        $dir = DOC_PATH . '/data/backup/sql';
        mkdir($dir . '/20200101000000', 0777, true);
        foreach (array('/old.sql.part', '/20200101000000/old_t.sql.part', '/fresh.sql.part') as $name) {
            file_put_contents($dir . $name, 'partial');
        }
        touch($dir . '/old.sql.part', time() - 7200);
        touch($dir . '/20200101000000/old_t.sql.part', time() - 7200);

        $this->assertTrue($controller->backupDB());
        $this->assertFileDoesNotExist($dir . '/old.sql.part');
        $this->assertFileDoesNotExist($dir . '/20200101000000/old_t.sql.part');
        $this->assertFileExists($dir . '/fresh.sql.part', '一小时内的可能是正在进行的备份，保留');
    }

    public function testFailsWhenBackupPathIsTaken(): void
    {
        $controller = $this->boot('mysqli');
        $this->conn->query('CREATE TABLE ay_bk_x (id INT PRIMARY KEY)');
        file_put_contents(DOC_PATH . '/data/backup', 'not a directory');

        $this->assertFalse($controller->backupDB());
        $this->assertFalse($controller->backupTable(array('ay_bk_x')));
    }

    public function testFailsWhenBackupDirectoryIsReadOnly(): void
    {
        $controller = $this->boot('mysqli');
        $this->conn->query('CREATE TABLE ay_bk_x (id INT PRIMARY KEY)');
        $dir = DOC_PATH . '/data/backup/sql';
        mkdir($dir, 0777, true);
        chmod($dir, 0555);
        if (is_writable($dir)) {
            $this->markTestSkipped('当前用户不受目录权限限制（如 root）');
        }

        $this->assertFalse($controller->backupDB());
        $this->assertSame(array(), glob($dir . '/*'));
    }

    private function boot(string $driver): DatabaseController
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        if (! extension_loaded('mysqli') || ! extension_loaded($driver)) {
            $this->markTestSkipped('缺少 mysqli 或 ' . $driver . ' 扩展');
        }
        $cfg = require ROOT_PATH . 'config/database.php';
        $c = isset($cfg['database']) ? $cfg['database'] : array();
        if (! in_array($c['type'] ?? '', array('mysqli', 'pdo_mysql'), true) || ! preg_match('/test|init/i', (string) ($c['dbname'] ?? ''))) {
            $this->markTestSkipped('config/database.php 未指向库名含 test 或 init 的 MySQL 测试库');
        }
        $host = $c['host'] ?? '127.0.0.1';
        $port = (int) ($c['port'] ?? 3306);
        // 账号通常只能建与测试库同前缀的库；随机后缀避免撞上残留库
        $suffix = '_bk' . bin2hex(random_bytes(4));
        $db = substr((string) $c['dbname'], 0, 64 - strlen($suffix)) . $suffix;
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($host, $c['user'], $c['passwd'], '', $port);
        if ($conn->connect_errno || ! $conn->query('CREATE DATABASE `' . $db . '` DEFAULT CHARSET utf8mb4')) {
            $this->markTestSkipped('无法连接 MySQL 或新建临时库');
        }
        $this->conn = $conn;
        $this->db = $db;
        // 备份中途致命错误（如内存耗尽）时 tearDown 不执行，进程退出时再清一次
        register_shutdown_function(function () {
            ini_set('memory_limit', '-1');
            $this->cleanup();
        });
        $conn->select_db($db);
        $conn->set_charset('utf8mb4');

        $this->docPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot-backup-' . bin2hex(random_bytes(4));
        mkdir($this->docPath . '/data', 0777, true);
        define('DOC_PATH', $this->docPath);
        define('DATA_DIR', '/data');
        require_once CORE_PATH . '/function/file.php';
        require_once CORE_PATH . '/basic/Basic.php';
        spl_autoload_register('core\\basic\\Basic::autoLoad');
        require_once TEST_ROOT . 'support/DatabaseTestSupport.php';
        db_set_database_config(array(
            'type' => $driver,
            'host' => $host,
            'user' => $c['user'],
            'passwd' => $c['passwd'],
            'port' => $port,
            'dbname' => $db,
            'charset' => 'utf8mb4',
        ));
        db_reset_all_drivers();
        return new DatabaseController();
    }

    private function cleanup(): void
    {
        if ($this->conn) {
            $this->conn->query('DROP DATABASE IF EXISTS `' . $this->db . '`');
            $this->conn->close();
            $this->conn = null;
        }
        if ($this->docPath !== '') {
            $this->removeTree($this->docPath);
            $this->docPath = '';
        }
    }

    private function checksums(array $tables): array
    {
        $sums = array();
        foreach ($tables as $table) {
            $sums[$table] = $this->conn->query('CHECKSUM TABLE `' . $table . '`')->fetch_row()[1];
        }
        return $sums;
    }

    private function dropTables(array $tables): void
    {
        foreach ($tables as $table) {
            $this->conn->query('DROP TABLE `' . $table . '`');
        }
    }

    // 按语句结尾分块执行，每块不超过 3MB，免得超过 max_allowed_packet；只有数据里含「;换行」且恰在块边界时才会切错
    private function restore(string $file): void
    {
        $chunk = array();
        $size = 0;
        foreach (explode(';' . PHP_EOL, (string) file_get_contents($file)) as $piece) {
            if ($chunk && $size + strlen($piece) > 3145728) {
                $this->execute(implode(';' . PHP_EOL, $chunk) . ';');
                $chunk = array();
                $size = 0;
            }
            $chunk[] = $piece;
            $size += strlen($piece) + 2;
        }
        $this->execute(implode(';' . PHP_EOL, $chunk));
    }

    private function execute(string $sql): void
    {
        $this->assertTrue($this->conn->multi_query($sql), $this->conn->error);
        do {
            if ($result = $this->conn->store_result()) {
                $result->free();
            }
        } while ($this->conn->more_results() && $this->conn->next_result());
        $this->assertSame(0, $this->conn->errno, $this->conn->error);
    }

    private function findParts(): array
    {
        $parts = array();
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->docPath, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (substr($file->getFilename(), -5) === '.part') {
                $parts[] = $file->getPathname();
            }
        }
        return $parts;
    }

    private function removeTree(string $path): void
    {
        if (is_dir($path) && ! is_link($path)) {
            chmod($path, 0777);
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
