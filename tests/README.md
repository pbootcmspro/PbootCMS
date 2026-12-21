# PbootCMS 原生 PHP 测试

测试由 PHPUnit 9 执行。开发环境需要 Composer；PHPUnit 只在开发时安装，不进入发布包。静态检查同样用 Composer。

## 静态检查

在仓库根目录、PHP 7.4 或更高版本上：

```bash
composer install
composer check
```

`composer check` 先跑 PHPCS（PHPCompatibility，目标版本 `7.4-`），再跑 PHPStan level 0。检查范围是 `apps/`、`core/`，排除 `core/extend` 和密文 `core/basic/Kernel.php`。错误使命令以非 0 退出。弃用警告会打印，不单独导致失败。

故意写入 `match`、`?->`、命名参数或已删除函数（如 `each()`）时检查失败。箭头函数、`??=`、类型化属性是 7.4 语法，不报错。

发版前在已经提交这些开发文件的分支上再跑：

```bash
composer check-dist
```

该命令用 `git archive` 生成源码包，并确认包内没有 `composer.json`、`composer.lock`、`vendor/`、PHPCS/PHPStan 配置、基线、Kernel 桩文件、`phpunit.xml.dist`、`tests/`、`docs/`。未提交时命令会失败。官网在线升级用的就是这份源码包解压后的目录。

## 运行

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite contract
vendor/bin/phpunit --testsuite integration
vendor/bin/phpunit --filter ValidateIf
vendor/bin/phpunit --filter ParserCompile
```

Windows 下执行 `vendor\bin\phpunit`，或在仓库根目录执行 `composer test`。

每个 `*Test.php` 都在独立 PHP 进程中执行，避免 `SITE_DIR` 等常量与静态状态跨文件互相污染。`phpunit.xml.dist` 开启 `processIsolation`。适配器只在隔离子进程里执行脚本；当前进程没有隔离时，该用例直接失败。

只输出 `SKIP:` 的文件记为 skipped。文件里同时有通过断言和 `SKIP:` 时，该文件记为 warning 并列出 SKIP 原因，不影响退出码。调试单个脚本可以直接执行：

```bash
php tests/unit/ValidateIfConditionTest.php
```

这样只能看输出，进程退出码不是断言结果。

## 新增测试

新测试写成 PHPUnit `TestCase`，按套件放在 `tests/phpunit/unit/`、`tests/phpunit/contract/` 或 `tests/phpunit/integration/`，文件名以 `Test.php` 结尾，不用改 `phpunit.xml.dist`。放在 `tests/phpunit/` 根目录的文件不会执行；`tests/unit/`、`tests/contract/`、`tests/integration/` 只放原有脚本，`TestCase` 放进去会失败。

需要项目函数和常量时，在 `setUp()` 中加载 `bootstrap.php`，不要写在文件顶层，并在类注释加 `@preserveGlobalState disabled`，避免主进程的状态带进用例：

```php
<?php

use PHPUnit\Framework\TestCase;

/**
 * @preserveGlobalState disabled
 */
final class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/bootstrap.php';
    }
}
```

## 可选环境

默认只用 SQLite。缺少下列环境时，相关用例列出 `SKIP` 原因，不算失败。

### MySQL

只能用专用测试库：库名必须含 `test` 或 `init`，否则相关用例 SKIP。这些用例会在库里建删临时表、建删同前缀的临时库，并临时改写 `ay_content` 的访问量。

| 开启方式 | 开启的用例 | 测试库要求 |
|---|---|---|
| `config/database.php` 的 `type` 为 `mysqli` 或 `pdo_mysql` 且能连接（两种 `type` 都需要 mysqli 扩展） | `DatabaseErrorModeTest`、`DbEnvErrorPageTest`、`VisitsCounterTest`、`AiConfigSaveValidationTest`、`MysqlBackupRestoreTest` | 已导入 `static/backup/sql/pbootcms.sql`；账号还要能建删 `<库名>_ai`、`<库名>_bk` 开头的临时库 |
| 环境变量 `PBOOT_TEST_MYSQL_URL=mysql://用户:密码@主机:端口/库名`，用户名和密码中的 `@`、`:`、`/` 等字符需百分号编码 | `InitMysqlSwitchTest` | 空库 |

`config/database.php` 是被跟踪的文件，本地改动不要提交，可以用 `git update-index --skip-worktree config/database.php` 让 Git 忽略。

### HTTP

环境变量 `PBOOT_TEST_BASE_URL` 设为指向当前工作区的站点地址（如 `http://127.0.0.1/PbootCMS`），开启 `UploadHtaccessHeadersHttpTest`，需要 curl 扩展。站点须为 Apache 并启用 mod_headers，`static/upload/` 目录须 `AllowOverride All`，否则该用例失败而不是 SKIP。

### PHP 扩展

- 没有 Imagick 时，动图缩放等相关用例 SKIP；
- GD 不支持 AVIF 时（PHP 8.1 以下，或编译时未启用 AVIF），AVIF 相关用例 SKIP。

## 目录

| 路径 | 说明 |
|---|---|
| `bootstrap.php` | 轻量环境，不启 Kernel |
| `phpunit/` | PHPUnit 适配器（在独立进程中执行原有脚本）和按套件分目录的新测试 |
| `support/` | Assert、ParserControllerHarness、DatabaseTestSupport |
| `fixtures/security/` | pboot:if 绕过 payload |
| `fixtures/parser/` | `Parser::compile` 模板片段与期望正文 |
| `fixtures/php8_upgrade_bootstrap/` | PHP 8 在线升级自举补丁文件清单 |
| `fixtures/excel/` | `.xlsx` 读取样本（两个工作表，含中文单元格） |
| `unit/` | 单函数/单方法（原有脚本，下同） |
| `integration/` | 多模块管线 |
| `contract/` | 源码/行为不变量 |
| `scripts/` | 子进程探测、自举补丁打包（`build_php8_bootstrap_patch.php`）、后台登录背景生成（`build_login_bg_svg.php`） |

## 安全测试约束

- payload 仅作死字符串，禁止 `eval`、写文件、外网请求
- 断言「未执行 / 标签已中和」，不断言恶意代码副作用

## 关联

- [Issue #28](https://github.com/pbootcmspro/PbootCMS/issues/28) — `{pboot:if}` 编码绕过
- `Parser::compile` 三十条 `par*` 规则的编译对照，以及 `error()` 退出的子进程隔离（`ParserCompileTest`）
- 审计 #6 — `AreaController` 区域编码与域名输入过滤（`AreaInputFilterTest` / `AreaControllerFilterContractTest`）
- 审计 #8 — 内容/栏目/站点标题与描述输入清洗（`TitleDescInputFilterTest` / `TitleDescControllerFilterContractTest`）
- 审计 #11 — 常规清缓存保留 `runtime/image`（`ClearCachePreserveImageTest` / `ClearCachePreserveImageContractTest`）
- Issue #26 / 审计 #7 — 站点统计代码完整输出（可信管理员；`StatisticalSanitizeTest` / `StatisticalSanitizeContractTest`）
- Issue #199 — `get_user_ip()` 可信代理与转发头解析（`GetUserIpTrustedProxyTest`）
- Issue #200 — UEditor 远程抓图 SSRF 加固（`RemoteFetchValidationTest` / `UeditorCrawlerSsrfContractTest`）
- Issue #223 — 批量复制内容清空自定义 URL 名称（`ContentCopyFilenameTest`）
- Issue #273 — 内置表格读取器替换为 SimpleXLSX 1.1.19（`SimpleXlsxReaderTest`）
- Issue #283 — 编译文件、页面缓存与配置缓存原子写入，冷启动补注入配置缓存（`WriteFileAtomicTest` / `RuntimeCacheAtomicWriteContractTest`）
- Issue #298 — 清理冗余图片收集正文任意上传文件、附件与内容扩展字段引用（`ImageExtRefCollectTest`）
- Issue #330 — AI 端点统一解析、草稿测试与旧 Key 保护、保存前校验不部分入库、OpenAI 兼容服务商（`AiEndpointResolveTest` / `AiRequestBehaviorTest` / `AiConfigSaveValidationTest` / `node tests/ai-config-page.test.js`）
- Issue #371、#380 — 后台登录背景使用 4K 无损 WebP（`LoginBgTest`），SVG 源图由脚本生成，不进发布包。维护默认图时，在仓库根目录运行 `php tests/scripts/build_login_bg_svg.php /tmp/bg.svg` 生成源图，按 3840 × 2160 导出为 PNG，再用 `cwebp -lossless bg.png -o apps/admin/view/default/images/bg.webp` 编码。站长更换背景的说明见 `apps/admin/view/default/css/login.css` 中 `background` 上方的注释。
- Issue #415 — MySQL 备份按原值分批导出，整库与单表备份恢复后逐表 CHECKSUM 一致，受限内存下可备份大表（`MysqlBackupRestoreTest`）
- Issue #420 — 后台每次请求按 `ucode` 刷新权限、菜单与区域；禁用/删除账号下一次请求退出（`AdminAuthRefreshTest` / `AdminAuthRefreshContractTest`）
- Issue #402 — 第三方代码清单 `docs/third-party.md` 与 `core/extend`、`ueditor/third-party` 目录同步（`ThirdPartyInventoryContractTest`）

