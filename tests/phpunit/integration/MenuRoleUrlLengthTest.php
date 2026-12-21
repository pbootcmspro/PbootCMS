<?php

declare(strict_types=1);

use app\admin\model\system\MenuModel;
use app\admin\model\system\RoleModel;
use PHPUnit\Framework\TestCase;

/**
 * 200 字符的菜单地址经新增菜单、角色保存后读出不截断（#421，MySQL）。
 *
 * 临时库由 static/backup/sql/pbootcms.sql 建表。MySQL 用例优先用 PBOOT_TEST_MYSQL_URL，否则用 config/database.php，
 * 库名须含 test 或 init，账号能建删同前缀的临时库；不满足时 SKIP。
 *
 * @covers \app\admin\model\system\MenuModel::addMenu
 * @covers \app\admin\model\system\RoleModel::modRole
 * @preserveGlobalState disabled
 */
final class MenuRoleUrlLengthTest extends TestCase
{
    /** @var mysqli|null */
    private $mysql;

    /** @var string */
    private $mysqlDb = '';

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
    public function testLongUrlSurvivesMenuAndRoleSave(string $driver): void
    {
        $this->boot($driver);

        $url = '/admin/' . str_repeat('x', 193);
        $this->assertSame(200, mb_strlen($url));

        $menus = new MenuModel();
        $this->assertTrue((bool) $menus->addMenu(array(
            'mcode' => 'M9001',
            'pcode' => '0',
            'name' => '长地址菜单',
            'url' => $url,
            'sorting' => 0,
            'status' => '1',
            'shortcut' => '0',
            'ico' => 'fa-link',
            'create_user' => 'test',
            'update_user' => 'test',
        )), '新增菜单成功');
        $this->assertSame($url, $menus->getMenu('M9001')->url, '菜单地址读出不截断');

        $roles = new RoleModel();
        $this->assertTrue((bool) $roles->addRole(array(
            'rcode' => 'R9001',
            'name' => '长地址角色',
            'description' => '',
            'create_user' => 'test',
            'update_user' => 'test',
        ), array(), array()), '新增角色成功');
        $this->assertTrue((bool) $roles->modRole('R9001', array('name' => '长地址角色2'), array(), array($url)), '保存角色权限成功');
        $this->assertSame(array($url), $roles->getRole('R9001')->levels, '角色权限读出不截断');
    }

    private function boot(string $driver): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        if (! extension_loaded($driver) || ! extension_loaded('mysqli')) {
            $this->markTestSkipped('缺少 ' . $driver . ' 或 mysqli 扩展');
        }
        $c = $this->mysqlConfig();
        if ($c === null) {
            $this->markTestSkipped('设置 PBOOT_TEST_MYSQL_URL，或让 config/database.php 指向库名含 test 或 init 的 MySQL 测试库');
        }

        $this->docPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pboot-menu-url-' . bin2hex(random_bytes(4));
        mkdir($this->docPath . '/data', 0777, true);
        define('DOC_PATH', $this->docPath);
        define('DATA_DIR', '/data');
        require_once CORE_PATH . '/function/file.php';
        require_once CORE_PATH . '/basic/Basic.php';
        spl_autoload_register('core\\basic\\Basic::autoLoad');
        require_once TEST_ROOT . 'support/DatabaseTestSupport.php';

        mysqli_report(MYSQLI_REPORT_OFF);
        $suffix = '_mu' . bin2hex(random_bytes(4));
        $db = substr($c['dbname'], 0, 64 - strlen($suffix)) . $suffix;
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
        $this->assertTrue($conn->multi_query((string) file_get_contents(ROOT_PATH . 'static/backup/sql/pbootcms.sql')), $conn->error);
        do {
            if ($result = $conn->store_result()) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
        $this->assertSame(0, $conn->errno, $conn->error);

        db_set_database_config(array(
            'type' => $driver,
            'host' => $c['host'],
            'user' => $c['user'],
            'passwd' => $c['passwd'],
            'port' => $c['port'],
            'dbname' => $db,
            'transaction' => false,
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

    private function cleanup(): void
    {
        if (class_exists('core\\database\\Mysqli', false) && function_exists('db_reset_all_drivers')) {
            db_reset_all_drivers();
        }
        if ($this->mysql) {
            $this->mysql->query('DROP DATABASE IF EXISTS `' . $this->mysqlDb . '`');
            $this->mysql->close();
            $this->mysql = null;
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
