# PbootCMS 原生 PHP 测试

无 Composer / PHPUnit 依赖，仅 PHP CLI。

## 运行

```bash
php tests/run.php
php tests/run.php --suite=unit
php tests/run.php --suite=integration
php tests/run.php --filter=ValidateIf
php tests/unit/ValidateIfConditionTest.php
```

`run.php` 会为每个 `*Test.php` 启动独立 PHP 进程，避免 `SITE_DIR` 等常量与静态状态跨文件互相污染。

## 目录

| 路径 | 说明 |
|---|---|
| `bootstrap.php` | 轻量环境，不启 Kernel |
| `support/` | Assert、ParserControllerHarness、DatabaseTestSupport |
| `fixtures/security/` | pboot:if 绕过 payload |
| `fixtures/php8_upgrade_bootstrap/` | PHP 8 在线升级自举补丁文件清单 |
| `fixtures/excel/` | `.xlsx` 读取样本（两个工作表，含中文单元格） |
| `unit/` | 单函数/单方法 |
| `integration/` | 多模块管线 |
| `contract/` | 源码/行为不变量 |
| `scripts/` | 子进程探测、自举补丁打包（`build_php8_bootstrap_patch.php`）、后台登录背景生成（`build_login_bg_svg.php`） |

## 安全测试约束

- payload 仅作死字符串，禁止 `eval`、写文件、外网请求
- 断言「未执行 / 标签已中和」，不断言恶意代码副作用

## 关联

- [Issue #28](https://github.com/pbootcmspro/PbootCMS/issues/28) — `{pboot:if}` 编码绕过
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

