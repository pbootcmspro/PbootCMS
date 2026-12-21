<?php

declare(strict_types=1);

use app\admin\model\IndexModel;
use app\admin\model\content\FormModel;
use PHPUnit\Framework\TestCase;

/**
 * 按 ucode 读取权限/菜单/区域；登录与后台请求共用（#420）。
 *
 * @covers \app\admin\model\IndexModel
 * @covers \app\admin\model\content\FormModel
 * @preserveGlobalState disabled
 */
final class AdminAuthRefreshTest extends TestCase
{
    /** @var string */
    private $dbPath = '';

    /** @var string */
    private $dbRel = '';

    protected function tearDown(): void
    {
        if (isset($_SESSION)) {
            $_SESSION = array();
        }
        db_reset_all_drivers();
        if ($this->dbPath !== '' && is_file($this->dbPath)) {
            @unlink($this->dbPath);
            foreach (array('-journal', '-wal', '-shm') as $suffix) {
                if (is_file($this->dbPath . $suffix)) {
                    @unlink($this->dbPath . $suffix);
                }
            }
            $this->dbPath = '';
        }
    }

    public function testSuperAdminAuth(): void
    {
        $model = $this->boot();
        $auth = $model->getUserAuth('10001');
        $this->assertIsObject($auth);
        $this->assertNotEmpty($auth->menus);
        $this->assertContains('cn', $auth->acodes);
        $this->assertSame('cn', $auth->acodes[0]);
        $this->assertArrayHasKey('cn', (array) $auth->area_map);
        $this->assertNotEmpty($auth->area_tree);
        $this->assertNotEmpty($auth->levels);
    }

    public function testRoleUserSeesRoleLevelsAndAreas(): void
    {
        $model = $this->boot();
        $this->seedEditor();
        $auth = $model->getUserAuth('10002');
        $this->assertIsObject($auth);
        $this->assertSame(array('R102'), $auth->rcodes);
        $this->assertContains('cn', $auth->acodes);
        $this->assertContains('/admin/Content/index', $auth->levels);
        $this->assertNotContains('/admin/User/index', $auth->levels);
        $this->assertNotEmpty($auth->menus);
    }

    public function testDisabledOrDeletedUserReturnsFalse(): void
    {
        $model = $this->boot();
        $this->seedEditor();
        $this->exec("UPDATE ay_user SET status='0' WHERE ucode='10002'");
        $this->assertFalse($model->getUserAuth('10002'));
        $this->exec("DELETE FROM ay_user WHERE ucode='10002'");
        $this->assertFalse($model->getUserAuth('10002'));
        $this->assertFalse($model->getUserAuth('19999'));
    }

    public function testRoleLevelAndAreaChangesAreVisible(): void
    {
        $model = $this->boot();
        $this->seedEditor();
        $before = $model->getUserAuth('10002');
        $this->assertContains('/admin/Content/index', $before->levels);

        $this->exec("DELETE FROM ay_role_level WHERE rcode='R102' AND level='/admin/Content/index'");
        $afterLevel = $model->getUserAuth('10002');
        $this->assertNotContains('/admin/Content/index', $afterLevel->levels);

        $this->exec("DELETE FROM ay_role_area WHERE rcode='R102'");
        $afterArea = $model->getUserAuth('10002');
        $this->assertSame(array(), array_values($afterArea->acodes));
        $this->assertSame(array(), $afterArea->area_tree);
    }

    public function testLoginUsesGetUserAuth(): void
    {
        $model = $this->boot();
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->assertFalse($model->login(array(
            'username' => 'admin',
            'password' => encrypt_string('wrong')
        )));

        $before = (int) $this->queryOne("SELECT login_count FROM ay_user WHERE ucode='10001'");
        $login = $model->login(array(
            'username' => 'admin',
            'password' => encrypt_string('123456')
        ));
        $this->assertIsObject($login);
        $this->assertIsObject($login->auth);
        $this->assertEquals($model->getUserAuth('10001'), $login->auth);
        $this->assertNotEmpty($login->auth->levels);
        $this->assertNotEmpty($login->auth->acodes);
        db_commit_sqlite();
        $after = (int) $this->queryOne("SELECT login_count FROM ay_user WHERE ucode='10001'");
        $this->assertSame($before + 1, $after);
    }

    public function testAddFormMenuWithoutSessionMenuTree(): void
    {
        $this->boot();
        if (! isset($_SESSION)) {
            @session_start();
        }
        $_SESSION = array('username' => 'editor');
        $form = new FormModel();
        $url = '/Form/index/fcode/2/action/showdata';
        $this->assertFalse((bool) $this->queryOne("SELECT id FROM ay_menu WHERE url LIKE '%fcode/2/action/showdata%'"));
        $this->assertTrue((bool) $form->addFormMenu(2));
        db_commit_sqlite();
        $row = $this->queryRow("SELECT mcode,pcode,name,url FROM ay_menu WHERE url='$url'");
        $this->assertSame('M157', $row['pcode']);
        $this->assertSame('搜集电话', $row['name']);
        $this->assertFalse($form->addFormMenu(2));
    }

    public function testAdminSetAuthKeepsOrResetsAcode(): void
    {
        $model = $this->boot();
        if (! isset($_SESSION)) {
            @session_start();
        }
        $auth = $model->getUserAuth('10001');
        $this->exec("INSERT INTO ay_area (acode,pcode,name,domain,is_default,create_user,update_user,create_time,update_time)
            VALUES ('en','0','English','',0,'admin','admin','2020-01-01','2020-01-01')");
        $auth2 = $model->getUserAuth('10001');
        $this->assertContains('en', $auth2->acodes);

        $_SESSION = array('acode' => 'en');
        admin_set_auth($auth2);
        $this->assertSame('en', session('acode'));
        $this->assertSame($auth2->levels, session('levels'));

        $_SESSION['acode'] = 'gone';
        admin_set_auth($auth2);
        $this->assertSame($auth2->acodes[0], session('acode'));

        $_SESSION['acode'] = 'en';
        admin_set_auth($auth2, true);
        $this->assertSame($auth2->acodes[0], session('acode'));
        $this->assertNotSame('en', session('acode'));
        $this->assertSame($auth->area_map['cn'], session('area_map')['cn']);
    }

    private function boot(): IndexModel
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
        if (! extension_loaded('sqlite3')) {
            $this->markTestSkipped('缺少 sqlite3 扩展');
        }
        $seed = ROOT_PATH . 'data' . DIRECTORY_SEPARATOR . 'pbootcms.db';
        if (! is_file($seed)) {
            $this->markTestSkipped('缺少 data/pbootcms.db');
        }
        defined('CONF_PATH') || define('CONF_PATH', ROOT_PATH . 'config');
        defined('RUN_PATH') || define('RUN_PATH', ROOT_PATH . 'runtime');

        require_once TEST_ROOT . 'support/DatabaseTestSupport.php';
        require_once CORE_PATH . '/function/file.php';
        require_once CORE_PATH . '/basic/Basic.php';
        require_once CORE_PATH . '/basic/Config.php';
        require_once CORE_PATH . '/basic/Model.php';
        require_once CORE_PATH . '/database/Builder.php';
        require_once APP_PATH . '/common/function.php';
        require_once APP_PATH . '/admin/model/IndexModel.php';
        require_once APP_PATH . '/admin/model/content/FormModel.php';
        spl_autoload_register('core\\basic\\Basic::autoLoad', true, true);

        $this->dbRel = '/data/admin_auth_refresh_' . getmypid() . '_' . bin2hex(random_bytes(3)) . '.db';
        $this->dbPath = ROOT_PATH . $this->dbRel;
        if (is_file($this->dbPath)) {
            @unlink($this->dbPath);
        }
        if (! copy($seed, $this->dbPath)) {
            $this->fail('无法复制测试库');
        }

        db_set_database_config(array(
            'type' => 'sqlite',
            'dbname' => $this->dbRel
        ));
        db_reset_all_drivers();
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        return new IndexModel();
    }

    private function seedEditor(): void
    {
        $pass = encrypt_string('123456');
        $this->exec("INSERT INTO ay_user (ucode,username,realname,password,status,login_count,last_login_ip,create_user,update_user,create_time,update_time)
            VALUES ('10002','editor','Editor','$pass','1',0,'0','admin','admin','2020-01-01','2020-01-01')");
        $this->exec("INSERT INTO ay_user_role (ucode,rcode) VALUES ('10002','R102')");
    }

    private function exec(string $sql): void
    {
        $sqlite = new SQLite3($this->dbPath);
        $sqlite->busyTimeout(5000);
        $ok = $sqlite->exec($sql);
        $sqlite->close();
        db_reset_sqlite_singleton();
        $this->assertTrue($ok, 'SQL failed: ' . $sql);
    }

    private function queryOne(string $sql)
    {
        db_commit_sqlite();
        $sqlite = new SQLite3($this->dbPath, SQLITE3_OPEN_READONLY);
        $val = $sqlite->querySingle($sql);
        $sqlite->close();
        return $val;
    }

    /** @return array<string, mixed> */
    private function queryRow(string $sql): array
    {
        db_commit_sqlite();
        $sqlite = new SQLite3($this->dbPath, SQLITE3_OPEN_READONLY);
        $row = $sqlite->querySingle($sql, true);
        $sqlite->close();
        $this->assertIsArray($row);
        return $row;
    }
}
