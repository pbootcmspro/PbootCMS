# 第三方代码清单

发布包内随附的第三方代码登记表，供发版前逐库对照上游、出现安全公告时判断影响范围与修复到达路径。`docs/` 已 export-ignore，本文件不进发布包。

## 使用说明

- 每个条目的标题是仓库内的实际路径，`tests/contract/ThirdPartyInventoryContractTest.php` 会校验路径存在、字段齐全，以及 `core/extend` 一级目录与本清单一致。增删、升级第三方代码时须同步本文件。
- 来源无法确认的字段写“待确认”，不得凭印象补全。上游地址后的括号标明依据：“文件头”“代码注释”为仓库内可查证据；“公开信息”为维护者常识，需在下次核对时确认。
- “本地改动”只记录有证据的差异（文件头声明、git 历史、测试守护）。未与上游同版本源码做过 diff 的，写明“待 diff 确认”，不写“无”。
- “上次核对”指本条目信息最近一次被人工核对的日期，核对时一并更新。

### 在线升级下发范围

在线升级由 `UpgradeController::check()` 按服务端下发的文件清单比对 md5，客户端不做目录过滤；过滤发生在服务端清单生成阶段，`config/`、`data/`、`static/`、`template/` 不下发（仓库内依据：`tests/contract/LlmsTxtContractTest.php` 的被过滤目录约定）。因此：

- `core/`、`apps/` 下的第三方代码：修复随在线升级到达存量站点。
- `template/`、`static/` 下的第三方代码：在线升级收不到，存量站点需站长手动替换；默认模板常被站长二次修改，替换前需提醒备份。

## 总表

| 位置 | 库 | 版本 | 许可 | 随在线升级下发 |
|---|---|---|---|---|
| `core/extend/code/Code.php` | 验证码类（自研） | 不适用 | 随 PbootCMS | 是 |
| `core/extend/code/elephant.ttf` | Elephant 字体 | 1.51 | 待确认（版权声明 All rights reserved） | 是 |
| `core/extend/excel` | SimpleXLSX / SimpleXLSXEx | 1.1.19 | MIT | 是 |
| `core/extend/qrcode` | PHP QR Code 合并版 | 1.1.4（Build 2010100721） | LGPL-3.0-or-later | 是 |
| `core/extend/ueditor` | UEditorPlus | 4.5.0 | 待确认 | 是 |
| `core/extend/ueditor/php` | UEditor PHP 后端 | 待确认 | 待确认 | 是 |
| `core/extend/ueditor/third-party/jquery-1.10.2.js` | jQuery | 1.10.2 | jquery.org/license | 是 |
| `core/extend/ueditor/third-party/webuploader` | WebUploader | 1.0.0 | 待确认 | 是 |
| `core/extend/ueditor/third-party/codemirror` | CodeMirror | 2.2 | 待确认 | 是 |
| `core/extend/ueditor/third-party/zeroclipboard` | ZeroClipboard | 2.0.0-beta.5 | MIT | 是 |
| `core/extend/ueditor/third-party/clipboard` | clipboard.js | 1.5.15 | MIT | 是 |
| `core/extend/ueditor/third-party/SyntaxHighlighter` | SyntaxHighlighter | 待确认 | 待确认 | 是 |
| `apps/admin/view/default/js/jquery-3.7.1.min.js` | jQuery | 3.7.1 | jquery.org/license | 是 |
| `apps/admin/view/default/layui` | Layui | 2.13.9 | MIT | 是 |
| `apps/admin/view/default/js/Sortable.min.js` | Sortable | 1.15.6 | MIT | 是 |
| `apps/admin/view/default/font-awesome` | Font Awesome Free | 6.7.2 | CC BY 4.0 / OFL 1.1 / MIT | 是 |
| `template/default/bootstrap` | Bootstrap | 5.3.8 | MIT | 否 |
| `template/default/fileinput` | bootstrap-fileinput | 5.5.4 | BSD-3-Clause | 否 |
| `template/default/js/jquery-3.7.1.min.js` | jQuery | 3.7.1 | jquery.org/license | 否 |
| `template/default/swiper` | Swiper | 14.2.0 | MIT | 否 |
| `template/default/css/animate.css` | animate.css | 4.1.1 | MIT | 否 |
| `template/default/js/wow.min.js` | WOW.js | 1.1.2 | MIT | 否 |
| `template/default/font-awesome` | Font Awesome Free | 6.7.2 | CC BY 4.0 / OFL 1.1 / MIT | 否 |

## core/extend

### `core/extend/code/Code.php` — 验证码类

- 用途：图形验证码生成（入口 `core/code.php`）
- 上游：无，自研（文件头为 PbootCMS 原作者版权块）
- 版本：不适用
- 许可：随 PbootCMS
- 本地改动：不适用（自研）；V3.2.19 将 `imagedestroy()` 改为 `gd_free_image()`
- 随在线升级下发：是
- 核对方式：不需对照上游；只需确认其依赖的字体许可（见下条）
- 上次核对：2026-12-11

### `core/extend/code/elephant.ttf` — Elephant 字体

- 用途：`Code.php` 绘制验证码字符（`imagettftext`）
- 上游：待确认。字体 name 表：家族名 Elephant，版本 Version 1.51，设计者 Matthew Carter，版权 “© 1992 Carter & Cone Type Inc. © 1992 Type Solutions, Inc. Portions © 1992 Microsoft Corp. All rights reserved.”
- 版本：1.51（取自字体 name 表）
- 许可：待确认。版权声明为 All rights reserved，仓库内未见再分发授权，存在许可风险，需另开 issue 评估是否换用开源字体（如 OFL 授权字体）
- 本地改动：未知（二进制文件），SHA-256 `327EE1DA1A144B1BD7970A8715DAF00159EE1D0A9A81AEB33DCBF02631ED56E7`，51652 字节
- 随在线升级下发：是
- 核对方式：读取字体 name 表（版权、版本），比对 SHA-256
- 上次核对：2026-12-11

### `core/extend/excel` — SimpleXLSX

- 用途：框架内置的 `.xlsx` 读取扩展，经 `core\basic\Basic::autoLoad()` 以 `core\extend\excel\SimpleXLSX` 加载，仓库内无业务调用，供二次开发使用；Issue #273 替换已停更的 Spreadsheet_Excel_Reader
- 上游：https://github.com/shuchkin/simplexlsx （文件头）
- 版本：标签 1.1.19，`src/SimpleXLSX.php`、`src/SimpleXLSXEx.php`（文件头）
- 许可：MIT，Copyright (c) 2012-2022 Sergey Shuchkin（文件头）
- 本地改动：仅将 `namespace Shuchkin;` 改为 `namespace core\extend\excel;`，以适配 `core\basic\Basic::autoLoad()`（文件头声明）
- 随在线升级下发：是
- 核对方式：下载上游 1.1.19 标签对应文件，diff 后应只有命名空间一行差异；`vendor/bin/phpunit --filter=SimpleXlsxReader`
- 上次核对：2026-12-11

### `core/extend/qrcode` — PHP QR Code

- 用途：`core/qrcode.php` 调用 `QRcode::png()` 输出二维码图片
- 上游：http://phpqrcode.sourceforge.net/ 、https://sourceforge.net/projects/phpqrcode/ （文件头）
- 版本：1.1.4，Build 2010100721，合并版（merged，单文件、禁用缓存与错误日志）（文件头）
- 许可：LGPL-3.0-or-later（文件头 “version 3 … or any later version”），基于 LGPL-2.1 的 libqrencode
- 本地改动：V3.2.19 新增 `QRimage::freeImage()`，PHP < 8.0 才调用 `ImageDestroy`，用于规避 PHP 8.5 弃用告警，由 `QrcodePhp85CompatTest` 守护；其余与上游 1.1.4 合并版的差异待 diff 确认
- 随在线升级下发：是
- 核对方式：下载上游 1.1.4 merged 包，diff `phpqrcode.php`；`vendor/bin/phpunit --filter=Qrcode`
- 上次核对：2026-12-11
- 备注：上游自 2010 年后无新版本。需求池中“替换为 chillerlan/php-qrcode”“PHP 8.6 下构造函数返回值弃用告警”另行处理

### `core/extend/ueditor` — UEditorPlus

- 用途：后台富文本编辑器（内容、单页、定制标签等）
- 上游：https://gitee.com/modstart-lib/ueditor-plus （代码注释，`ueditor.all.js` 引用该仓库 issue）
- 版本：4.5.0（`ueditor.all.js`、`ueditor.parse.js` 文件头及 `UE.version`）；V3.2.29 引入
- 许可：待确认（发布文件未附许可声明）
- 本地改动：以下为本仓库测试守护的行为，是否全部为本地补丁待与上游 v4.5.0 发布包 diff 确认：
  - `ueditor.config.js`：`initialFrameHeight` 600、`autoHeightEnabled` false（Issue #319，`UeditorFixedHeightContractTest`），以及上传接口地址等站点化配置
  - `ueditor.all.js` / `ueditor.all.min.js`：insertimage 净化 src/title/alt 并输出 alt（`sanitizeInsertImageItem`、`unhtmlForUrl`，`UeditorImageAltTest`）
  - `dialogs/image/image.js`：`getImageAltFromSrc`（`UeditorImageAltTest`）
- 随在线升级下发：是
- 核对方式：下载上游 v4.5.0 发布包，对 `ueditor.all.js`、`ueditor.config.js`、`dialogs/`、`lang/`、`themes/` 做目录 diff；`vendor/bin/phpunit --filter=Ueditor`
- 上次核对：2026-12-11

### `core/extend/ueditor/php` — UEditor PHP 后端

- 用途：编辑器上传、远程抓图、文件列表接口（`controller.php` 分发至 `action_*.php`）
- 上游：百度 UEditor PHP 后端（`config.json` 注释指向 fex.baidu.com/ueditor）；源码仓库待确认
- 版本：待确认（文件内无版本号；V3.2.5 起已在仓库）
- 许可：待确认
- 本地改动：大量安全加固，已偏离上游，升级 UEditorPlus 时不得整体覆盖本目录：
  - `controller.php`：后台会话鉴权（V3.2.13）
  - `Uploader.class.php`：`saveRemote` 改走 `remote_fetch_image()`，移除 `gethostbyname`/`get_headers`/`readfile` 直连（Issue #200，`UeditorCrawlerSsrfContractTest`）
  - `action_crawler.php`：`set_time_limit(30)`、远程抓图开关 `ueditor_catch_remote_enabled()`（V3.2.30，`UeditorCatchRemoteSwitchTest`）
  - `action_upload.php`：SVG/SVGZ/AVIF 上传加固（`SvgAvifUploadHardenContractTest`）
  - `config.json`：上传路径、扩展名白名单、`catcherLocalDomain` 等站点化配置
- 随在线升级下发：是
- 核对方式：以 git 历史为准逐文件确认；上游公告涉及上传/抓图时，对照上述加固点判断是否已覆盖
- 上次核对：2026-12-11

### `core/extend/ueditor/third-party/jquery-1.10.2.js` — jQuery

- 用途：UEditorPlus 附带，图片、附件、视频、Word 图片转存、公式对话框引用（`dialogs/*/*.html`）
- 上游：https://github.com/jquery/jquery （公开信息）
- 版本：1.10.2（文件头）
- 许可：jquery.org/license（文件头）
- 本地改动：未见本地改动记录，待 diff 确认
- 随在线升级下发：是
- 核对方式：与官方 1.10.2 压缩版比对 SHA-256
- 上次核对：2026-12-11
- 备注：1.x 已停止维护，存在公开 XSS 类 CVE（如 CVE-2015-9251、CVE-2019-11358、CVE-2020-11022/11023），影响范围限于后台编辑器对话框，替换另开 issue

### `core/extend/ueditor/third-party/webuploader` — WebUploader

- 用途：编辑器图片、附件、视频、Word 图片转存对话框的上传组件
- 上游：https://github.com/fex-team/webuploader （公开信息）
- 版本：1.0.0（文件头 `WebUploader 1.0.0`）；内嵌 browser-image-compression 2.0.2（代码注释 https://github.com/Donaldcwl/browser-image-compression ）
- 许可：待确认（文件头未声明）
- 本地改动：未见本地改动记录，待 diff 确认（UEditorPlus 发布包可能已改过）
- 随在线升级下发：是
- 核对方式：与 UEditorPlus v4.5.0 发布包同名文件 diff
- 上次核对：2026-12-11
- 备注：内嵌的 browser-image-compression 默认 `libURL` 为 `https://cdn.jsdelivr.net/npm/browser-image-compression@2.0.2/...`，启用 Web Worker 压缩时会运行时加载外部脚本

### `core/extend/ueditor/third-party/codemirror` — CodeMirror

- 用途：编辑器“源码”模式的代码高亮（`ueditor.all.js` 按需加载）
- 上游：https://github.com/codemirror/codemirror5 （公开信息）
- 版本：2.2（文件头 `CodeMirror version 2.2`）
- 许可：待确认（文件头未声明）
- 本地改动：未见本地改动记录，待 diff 确认
- 随在线升级下发：是
- 核对方式：与 UEditorPlus v4.5.0 发布包同名文件 diff
- 上次核对：2026-12-11

### `core/extend/ueditor/third-party/zeroclipboard` — ZeroClipboard

- 用途：编辑器复制粘贴插件在旧版浏览器下的剪贴板支持（Flash，`ueditor.all.js` 按需加载）
- 上游：https://github.com/zeroclipboard/zeroclipboard （公开信息）
- 版本：2.0.0-beta.5（文件头）
- 许可：MIT，Copyright (c) 2014 Jon Rohan, James M. Greene（文件头）
- 本地改动：未见本地改动记录，待 diff 确认
- 随在线升级下发：是
- 核对方式：与 UEditorPlus v4.5.0 发布包同名文件 diff
- 上次核对：2026-12-11
- 备注：依赖 `ZeroClipboard.swf`，Flash 已停止支持

### `core/extend/ueditor/third-party/clipboard` — clipboard.js

- 用途：编辑器公式、Word 图片转存对话框的复制到剪贴板
- 上游：https://zenorocha.github.io/clipboard.js （文件头）
- 版本：1.5.15（文件头）
- 许可：MIT © Zeno Rocha（文件头）
- 本地改动：未见本地改动记录，待 diff 确认
- 随在线升级下发：是
- 核对方式：与 UEditorPlus v4.5.0 发布包同名文件 diff
- 上次核对：2026-12-11
- 备注：目录内另有 `clipboard.swf`，Flash 已停止支持

### `core/extend/ueditor/third-party/SyntaxHighlighter` — SyntaxHighlighter

- 用途：`ueditor.parse.js` 渲染内容中的代码块时按需加载的语法高亮
- 上游：https://github.com/syntaxhighlighter/syntaxhighlighter （公开信息）
- 版本：待确认（`shCore.js` 未标注 SyntaxHighlighter 版本；内嵌 XRegExp 1.5.1）
- 许可：待确认；内嵌 XRegExp 为 MIT（文件头）
- 本地改动：未见本地改动记录，待 diff 确认
- 随在线升级下发：是
- 核对方式：与 UEditorPlus v4.5.0 发布包同名文件 diff
- 上次核对：2026-12-11

## apps/admin/view/default

### `apps/admin/view/default/js/jquery-3.7.1.min.js` — jQuery

- 用途：后台页面通用脚本依赖
- 上游：https://github.com/jquery/jquery （公开信息）
- 版本：3.7.1（文件头）；V3.2.27 引入
- 许可：jquery.org/license（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：是
- 核对方式：与官方 3.7.1 压缩版比对 SHA-256
- 上次核对：2026-12-11

### `apps/admin/view/default/layui` — Layui

- 用途：后台 UI 框架（表单、表格、弹层、标签页等）
- 上游：https://github.com/layui/layui （公开信息）
- 版本：2.13.9（`layui.js` 文件头）；V3.2.26 引入
- 许可：MIT（`layui.js` 文件头）
- 本地改动：未见本地改动记录，待 diff 确认；后台适配样式写在 `css/comm.css`，不在库内
- 随在线升级下发：是
- 核对方式：与官方 2.13.9 发布包 diff `layui.js`、`css/layui.css`、`font/`
- 上次核对：2026-12-11

### `apps/admin/view/default/js/Sortable.min.js` — Sortable

- 用途：后台拖拽排序
- 上游：git://github.com/SortableJS/Sortable.git （文件头）
- 版本：1.15.6（文件头）；V3.2.29 引入
- 许可：MIT（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：是
- 核对方式：与官方 1.15.6 压缩版比对 SHA-256
- 上次核对：2026-12-11

### `apps/admin/view/default/font-awesome` — Font Awesome Free

- 用途：后台图标（`css/all.min.css`、`css/v4-shims.min.css` 兼容旧类名、`webfonts/`）
- 上游：https://fontawesome.com （文件头）
- 版本：6.7.2（文件头）；V3.2.29 引入
- 许可：图标 CC BY 4.0、字体 SIL OFL 1.1、代码 MIT（文件头，目录内附 `LICENSE.txt`）
- 本地改动：未见本地改动记录，待与官方 6.7.2 Free 包比对
- 随在线升级下发：是
- 核对方式：与官方 6.7.2 Free Web 包比对 SHA-256
- 上次核对：2026-12-11

## template/default

本节均不随在线升级下发，安全修复需站长手动更新模板目录。

### `template/default/bootstrap` — Bootstrap

- 用途：前台默认模板栅格与组件（`css/bootstrap.min.css`、`js/bootstrap.bundle.min.js`）
- 上游：https://getbootstrap.com/ （文件头）
- 版本：5.3.8（文件头）；V3.2.28 引入
- 许可：MIT（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：否
- 核对方式：与官方 5.3.8 dist 比对 SHA-256
- 上次核对：2026-12-11

### `template/default/fileinput` — bootstrap-fileinput

- 用途：前台上传控件（`html/comm/upload.html`）
- 上游：http://plugins.krajee.com/file-input （文件头）
- 版本：5.5.4（文件头）；V3.2.27 引入
- 许可：BSD-3-Clause（文件头，目录内附 `LICENSE.md`）
- 本地改动：未见本地改动记录，待 diff 确认
- 随在线升级下发：否
- 核对方式：与官方 v5.5.4 发布包 diff `js/`、`css/`、`themes/`
- 上次核对：2026-12-11

### `template/default/js/jquery-3.7.1.min.js` — jQuery

- 用途：前台默认模板脚本依赖
- 上游：https://github.com/jquery/jquery （公开信息）
- 版本：3.7.1（文件头）；V3.2.27 引入
- 许可：jquery.org/license（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：否
- 核对方式：与官方 3.7.1 压缩版比对 SHA-256
- 上次核对：2026-12-11

### `template/default/swiper` — Swiper

- 用途：前台轮播（`html/index.html`、`html/product.html`）
- 上游：https://swiperjs.com （文件头）
- 版本：14.2.0（文件头）；V3.2.28 引入
- 许可：MIT（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：否
- 核对方式：与官方 14.2.0 `swiper-bundle.min.*` 比对 SHA-256
- 上次核对：2026-12-11

### `template/default/css/animate.css` — animate.css

- 用途：前台动画样式
- 上游：https://animate.style/ （文件头）
- 版本：4.1.1（文件头）；V3.2.28 引入
- 许可：MIT（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：否
- 核对方式：与官方 4.1.1 `animate.min.css` 比对 SHA-256
- 上次核对：2026-12-11

### `template/default/js/wow.min.js` — WOW.js

- 用途：前台滚动入场动画，`html/comm/foot.html` 引入，`js/aoyun.js` 执行 `new WOW().init()`，与 animate.css 配合，模板元素用 `wow` 类触发
- 上游：https://github.com/matthieua/WOW （公开信息）
- 版本：1.1.2（文件头 `WOW - v1.1.2 - 2015-04-07`）；V3.2.5 起已在仓库
- 许可：MIT，Copyright (c) 2015 Matthieu Aussaguel（文件头）
- 本地改动：未见本地改动记录，待与官方文件比对
- 随在线升级下发：否
- 核对方式：与官方 1.1.2 `dist/wow.min.js` 比对 SHA-256
- 上次核对：2026-12-12
- 备注：上游后续版本改为 GPL-3.0 与商业授权（公开信息），升级前须先核对许可

### `template/default/font-awesome` — Font Awesome Free

- 用途：前台默认模板图标
- 上游：https://fontawesome.com （文件头）
- 版本：6.7.2（文件头）；V3.2.28 引入
- 许可：图标 CC BY 4.0、字体 SIL OFL 1.1、代码 MIT（文件头，目录内附 `LICENSE.txt`）
- 本地改动：未见本地改动记录，待与官方 6.7.2 Free 包比对
- 随在线升级下发：否
- 核对方式：与官方 6.7.2 Free Web 包比对 SHA-256
- 上次核对：2026-12-11

## 已知关注点

以下为盘点中发现、本期不处理的事项，需另开 issue：

- `core/extend/code/elephant.ttf`：商业字体版权声明（All rights reserved），未见再分发授权。
- `core/extend/ueditor/third-party/jquery-1.10.2.js`：已停止维护，存在公开 XSS 类 CVE。
- `core/extend/ueditor/third-party/webuploader`：内嵌图片压缩库默认从 jsDelivr 运行时加载脚本。
- `core/extend/ueditor/third-party/zeroclipboard`、`clipboard`：附带 `.swf`，Flash 已停止支持。
- `core/extend/qrcode`：上游自 2010 年后无更新，替换评估见需求池。
- `template/default` 全部条目：在线升级不下发，存量站点需手动更新。
