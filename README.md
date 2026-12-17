# BlueLotus XSSReceiver Pro v4.8.0

> 本项目基于原 [BlueLotus_XSSReceiver](https://github.com/firesunCN/BlueLotus_XSSReceiver) (作者: firesun / 蓝莲花战队) 进行二次开发升级。
> 原项目是一个优秀的CTF比赛练手项目，设计理念出色，时至今日仍能正常使用。
> **BlueLotus_XSSReceiver_PRO 在保持原项目核心定位和轻量化设计的基础上进行了渐进式现代化改造。**
>
> 本项目仅供学习交流使用，**严禁用于任何非法用途**。

## 定位

- 学习 Web 安全
- CTF 竞赛
- 本地靶场
- 授权 SRC 漏洞验证

的数据接收和分析平台。

## Pro版新增功能

- **PHP 8.x 全面兼容** — 移除所有废弃语法，适配最新PHP版本
- **安全加固** — CSRF Token防护、Session固定防护
- **项目管理** — 支持多个独立测试项目，每个项目独立标识和Token
- **日志搜索与导出** — 关键字搜索、JSON/CSV导出
- **数据统计分析** — 今日/最近7天统计、IP TOP10排行
- **现代化架构** — Controller/Service/Storage分层已完整接线，api.php精简为路由层
- **Docker部署说明** — 当前需自行编写 Dockerfile 构建，无官方镜像或一键部署配置
- **API增强** — 标准化的JSON API，支持搜索/导出/统计
- **SSRF防护** — keepsession.php URL白名单校验，协议限制，curl重定向协议约束
- **密码安全** — 哈希逻辑集中至 App\Helper\PasswordHasher，login校验改用 hash_equals
- **代码去重** — dio.php XSS记录函数与FileStorage重复逻辑已消除，functions.php胶水层已移除

## 与原项目的兼容性

- 保持原有URL路由结构（index.php / admin.php / api.php）
- 保持原有config.php格式（新增PROJECTS配置项）
- 保持原有数据文件格式（完全兼容旧数据）
- 保持原有JS模板系统
- 保持原有keepsession、邮件通知全部功能

## 平台说明
* 本平台设计理念: 简单配置即可使用，无需数据库，无需其他组件支持，可直接在php虚拟空间使用
* SAE用户请切换到sae分支，并阅读sae分支下的README.md

![](./guide/mainpanel.png)

## 安装说明
###自动安装
* 安装http server与PHP环境（Ubuntu: sudo apt-get install apache2 php8.2 libapache2-mod-php8.2）
* 上传所有文件至空间根目录
* 访问`http://网站地址/`
 
![](./guide/install.png)

* 根据提示配置xss平台
* 安装时为 PHP 运行账户授予数据、模板、我的 JS 目录及生成配置所需的最小写权限；安装后收回项目根目录的写权限，不要递归赋予所有用户写权限。
* 完成安装，访问`http://网站地址/admin.php登录后台`
* 新安装默认开启唯一记录 ID、认证加密 v2、模板版本管理，并拒绝默认密码 `bluelotus` 与弱加密口令；安装前需 PHP OpenSSL 支持 AES-256-GCM。
* 安装程序会生成现代密码哈希（Argon2id/bcrypt）；使用现代哈希登录**必须通过 HTTPS**。纯 HTTP 本地环境如需沿用旧式挑战应答登录，可将 `config.php` 的 `PASS` 改为旧版 32 位哈希（`config-sample.php` 保留默认示例）或仅部署在可信 TLS 反向代理后并启用 `AUTH_TRUST_X_FORWARDED_PROTO`。
* 安装完成后可运行 `php self-check.php` 查看安全自检告警，并参考 [安全加固指南](docs/security-hardening.md)（数据目录建议放到 Web 根目录外）。
* 当有请求访问/index.php?a=xxx&b=xxxx，所有携带数据包括get，post，cookie，httpheaders，客户端信息都会记录
* 如不做二次开发，可直接删除根目录下diff、guide、src目录
* 如果有权限，请开启Apache中的AllowOverride以使.htaccess生效（可选）
	* xss数据存储路径将被设置为禁止web访问
	* js模板存储路径、我的js存储路径将被设置为仅允许访问js文件

###Docker部署
本项目不提供官方Docker镜像，有需要请自行编写Dockerfile构建。

###Windows phpStudy部署
* 将项目放入phpStudy的WWW目录，确保PHP >= 8.0
* 访问 `http://localhost/install.php` 完成安装

###手动安装
* 安装http server与PHP环境（Ubuntu: sudo apt-get install apache2 php8.2 libapache2-mod-php8.2）
* 上传所有文件至空间根目录
* 将config-sample.php重命名为config.php，修改config.php，指定xss数据、我的js、js模板的存放目录，以及数据是否启用加密、加密密码、与加密方法（详细说明见文件注释）
```php
define('PASS', '2a05218c7aa0a6dbd370985d984627b8'); // 建议替换为现代哈希
define('DATA_PATH', 'data'); // 建议放到 Web 根目录外
define('UNIQUE_RECORD_ID_ENABLE', true);
define('JS_TEMPLATE_PATH', 'template');
define('MY_JS_PATH', 'myjs');
define('TEMPLATE_VERSION_ENABLE', true);
define('ENCRYPT_ENABLE', true);
define('ENCRYPT_PASS', 'CHANGE_ME_STRONG_PASSPHRASE'); // 必须替换
define('ENCRYPT_TYPE', 'RC4'); // 旧格式兼容
define('ENCRYPT_V2_ENABLE', true);
```
* PASS 为登录密码哈希。推荐生成现代哈希（Argon2id/bcrypt，登录需要 HTTPS）：`php -r 'require "app/autoload.php"; echo \App\Helper\PasswordHasher::hash("你的密码");'`
* 若继续使用旧版 32 位哈希（挑战应答兼容 HTTP），可运行: `php -r 'define("IN_XSS_PLATFORM", true); require "app/autoload.php"; echo \App\Helper\PasswordHasher::legacyHash("你的密码");'`
* `config-sample.php` 中的 `PASS` 示例为旧版 32 位哈希（默认密码 `bluelotus`）；`AUTH_TRUST_X_FORWARDED_PROTO` 仅在可信 TLS 反向代理后开启。
* 赋予`DATA_PATH`，`MY_JS_PATH`，`JS_TEMPLATE_PATH`对应的目录写权限
* 当有请求访问/index.php?a=xxx&b=xxxx，所有携带数据包括get，post，cookie，httpheaders，客户端信息都会记录
* 可访问admin.php登录查看记录的数据，初始登录密码bluelotus
* 如不做二次开发，可直接删除根目录下diff、guide、src目录
* 如果有权限，请开启Apache中的AllowOverride以使.htaccess生效（可选）
	* DATA_PATH被设置为禁止web访问
	* MY_JS_PATH与JS_TEMPLATE_PATH被设置为仅允许访问js文件
	
![](./guide/login.png)

## 目前支持功能
* 自动判断携带数据是否base64编码，可自动解码

![](./guide/base64.png)

* 记录所有可记录的数据，并可根据ip判断位置，根据useragent判断操作系统与浏览器

![](./guide/info.png)

* 新消息提醒，仿QQ邮箱新消息提醒框，可实时获得数据

![](./guide/newmessage.png)

* 支持简单的查找功能

![](./guide/search.png)

* 启用CSP；当前script与style均允许unsafe-inline
* 挑战应答式的登录校验，session绑定ip与useragent
* 密码输错五次封IP，误封请删除`DATA_PATH`/forbiddenIPList.dat文件
* 可以通过平台直接维护用于xss的js文件（详细说明见下）
* 记录数达到 `LARGE_DATASET_WARN`（默认 2000）时后台会提示数据量较大（设为 0 关闭）；单人 CTF 推荐定期导出归档

## js公用模板模块

![](./guide/jstemplate.png)

* 用户可添加一些js通用模板，在我的js里可随时插入js模板
* 采用ace编辑器，支持js语法高亮，语法错误检查

![](./guide/editor.png)

* 使用js_beautify实现js代码格式化，可随时格式化js代码
* 使用jsmin实现js代码压缩，可随时压缩js代码
* 支持复制js代码的url到剪切板（需要浏览器支持flash）
* 提供了一些常用的js模板，包括前几天心血来潮研究的用js截图，许多模板都是来自各大xss平台，但是又记不起来是分别来自哪，只能再次对各位安全研究人员表示感谢

## 我的js模块

![](./guide/myjs.png)

* 用户可随时插入js模板
* 部分整合[xssor](https://github.com/evilcos/xssor)功能，方便生成payload，xssor有跟强大的功能，大家可以去follow evilcos的github

![](./guide/xssor.png)

## JS模板版本管理 (Pro新增，默认关闭)

* 新安装默认启用；也可在 `config.php` 设置 `define('TEMPLATE_VERSION_ENABLE', true);`（`TEMPLATE_VERSION_LIMIT` 默认 20）。
* 公共模板与我的 JS 的新增、修改、改名、恢复自动保留历史快照；管理页编辑面板提供「历史版本」下拉与「查看」「恢复」按钮。
* 历史数据保存在 `DATA_PATH/template-versions/`，描述快照继续经 `Crypto` 加密；版本目录随 `DATA_PATH` 一起备份。
* 关闭开关时行为与旧版一致，不创建版本目录；旧条目在首次写入时自动生成 `legacy` 基础版本。升级后请运行 `php self-check.php` 查看当前配置告警。
* 删除条目/清空会同时清理对应历史；详细设计、API 与迁移工具衔接见 [Payload 模板版本管理](docs/payload-template-versioning.md)。

## keepsession功能
* 需要在config.php开启
* 如果请求的get或post或cookie中带有keepsession=1，则这条记录会被keepsession
* 请设置脚本或者网站监控定期访问keepsession.php
* 请将cookie存在cookie参数，url存在location参数（传递方法可get可post可cookie），如`index.php?keepsession=1&cookie=aaa&location=bbb`,keepsession.php将会定期使用cookie aaa去访问bbb
* cookie和location参数支持base64编码，keepsession.php会自动判断，自动解码
* 如果不设置location，将会使用HTTP Referer作为url
* keepsession.php使用`flock($pid, LOCK_EX|LOCK_NB)`实现单例运行（由于windows下不支持无阻塞锁定，所以最好删除keepsession.php里的`set_time_limit(0)`），可自行加上sleep防止keepsession.php被恶意频繁访问
* 请自己做好SSRF防护

## 邮件提醒
修改config.php相关配置即可，默认关闭，开启后，每次接收到xss都会发邮件通知，需要短信提醒的直接把接收邮箱设置为手机邮箱即可

```
define('MAIL_ENABLE', false);//开启邮件通知
define('SMTP_SERVER', 'smtp.xxx.com');//smtp服务器
define('SMTP_PORT', 465);//端口
define('SMTP_SECURE', 'ssl');
define('MAIL_USER', 'xxx@xxx.com');//发件人用户名
define('MAIL_PASS', 'xxxxxx');//发件人密码
define('MAIL_FROM', 'xxx@xxx.com');//发件人地址（需真实，不可伪造）
define('MAIL_RECV', 'xxxx@xxxx.com');//接收通知的邮件地址
```
## 项目管理 (Pro新增)

在 `config.php` 中配置 `PROJECTS`:

```php
define('PROJECTS', [
    'default' => ['name' => '默认项目', 'token' => null],
    'src_a'   => ['name' => 'SRC测试-A厂商', 'token' => '自定义token'],
]);
```

XSS Payload 中通过 `proj` 或 `token` 参数指定项目。Token 仅用于分类，不是接收鉴权；未知 Token 归入默认项目，不提供项目级权限隔离。

```
# 方式1: 项目标识
http://你的站点/?proj=src_a&cookie=xxx

# 方式2: 独立Token
http://你的站点/?token=自定义token&cookie=xxx

# 无参数默认走 default 项目(向后兼容)
```

## API接口 (Pro新增)

| 端点 | 说明 |
|------|------|
| `api.php?cmd=search&keyword=X&project=Y` | 关键字搜索 |
| `api.php?cmd=stats&project=Y` | 统计: 总计/今日/最近7天/TOP IP |
| `api.php?cmd=export_json&project=Y` | 导出JSON文件 |
| `api.php?cmd=export_csv&project=Y` | 导出CSV文件(BOM，Excel兼容) |
| `api.php?project_cmd=list` | 获取项目列表 |

管理界面的列表、搜索与统计按选中项目处理；导出包含该项目全部记录，不受关键词影响。新消息通知仍覆盖所有项目，清空操作会删除所有项目记录。旧 API 不传项目的 `cmd=list` 仍返回全部项目。

嵌套请求参数以原结构保存并在详情中按 JSON 展示。最多允许根数组下 32 层嵌套；超过限制返回 HTTP 400。非法 UTF-8 以替代字符保存。搜索匹配已存储的 HTML 实体文本及 Base64 解码字段，中文直接匹配，不会对历史数据反向解码或改写。

### 本地验证与前端产物

使用 PHP 8.x CLI 和 Node.js，无需安装测试框架：

```text
php tests/regression.php
php tests/receiver.php
php tests/record-ids.php off
php tests/record-ids.php RC4
php tests/concurrent-records.php
node scripts/build-panel.js
node tests/panel.js
```

PHP 测试只在新建的系统临时目录写入合成数据，不读取真实配置。前端脚本使用仓库自带 JSMin 重新生成 `static/js/loadxsspanel.min.js`，管理页实际加载该文件。当前验证不包含真实浏览器布局或生产部署。

实施进度、验证与恢复限制见 [优化计划](docs/optimization-plan.md) 和 [恢复步骤](docs/recovery-runbook.md)。

### 唯一记录 ID（分阶段启用）

新旧记录均可读取，API 返回字符串 `id`，`request_time` 继续表示原请求时间。新格式为 `十位秒时间-32位随机十六进制值`，外部调用方应以完整 `id` 查询/删除，CSV 的 ID 列也使用该值。

`UNIQUE_RECORD_ID_ENABLE` 默认关闭，保留旧格式写入。先部署兼容读取版本并备份、演练恢复，再在实际 `config.php` 中设置 `define('UNIQUE_RECORD_ID_ENABLE', true);` 启用唯一 ID，避免同秒覆盖。关闭开关仍可读新记录，但旧格式写入的覆盖风险会恢复。新建使用同目录硬链接排他发布，文件系统必须支持；不支持时返回保存失败。

当前本地未加密、RC4 及 AES 均已通过混合记录回归；AES 的作用域及 PHP 8.2 转换警告已修复，并验证旧密文样本兼容。恢复时须使用双格式兼容版本，不能直接退回仅识别十位 ID 的版本。

所有 API 请求包括导出均需登录会话和 `X-CSRF-Token` 请求头，单独 Referer 不再被接受。管理页已为 jQuery、jQWidgets 独立 AJAX 和下载请求设置 Token；自定义调用方需同步升级。无效 Token 返回 HTTP 403。

保活仅默认允许与平台相同协议、主机、端口的目标。白名单可指定 `host:port`；不带端口的主机仅允许相应 HTTP/HTTPS 默认端口。每次重定向重新校验，跨主机使用显式白名单，DNS 解析与网络隔离仍需部署方控制。cURL 缺失时保活返回 503，不再因扩展未加载而显示内部错误。

完整离线回归可运行 `pwsh -File tests/run.ps1 -Php <PHP8可执行路径>`；发布前校验可运行 `pwsh -File scripts/verify-release.ps1 -Php <PHP8可执行路径>`（版本号一致性、敏感文件、PHP 语法、JS 产物与回归）。真实 HTTP 与浏览器验证使用 `tests/prepare-web.ps1` 生成的隔离副本，配置和测试凭据均为合成值；`tests/web.mjs` 只接受回环目标。性能原始数据见 [本地基线](docs/performance-baseline.json)，依赖清单见 [依赖清单与升级评估](docs/dependencies.md) 与 [维护边界](docs/maintenance-boundaries.md)。

## 修改数据加密密码，加密方式

* 本平台对xss记录、ip封禁列表、js的说明（仅说明）加密，用户可设置是否加密、密码以及旧格式加密方式（AES/RC4）。
* 3.0 版本起旧格式默认加密方式为 RC4；v4.4.0 新增认证加密格式 `BLS2:`（AES-256-GCM），读取时自动识别新旧格式。
* `ENCRYPT_V2_ENABLE` 默认 `false`，新写入保持旧格式；设为 `true`（需 `ENCRYPT_ENABLE=true`）后新写入使用 v2。旧记录无需修改即可读取。
* 迁移/更换加密密码仍需重新加密记录、封禁 IP 列表、JS 描述。`change_encrypt_pass.php` 已改为 CLI-only 工具，不再支持旧版位置参数写法：

```text
php change_encrypt_pass.php --dry-run [--new-pass=新密码]
php change_encrypt_pass.php --apply --backup-dir=备份目录 [--new-pass=新密码]
php change_encrypt_pass.php --restore --backup-dir=备份目录
```

* `--dry-run` 只扫描并报告数量/无效项，不写文件；`--apply` 先备份并生成 SHA-256 清单，再逐文件同目录原子替换；`--restore` 校验备份哈希后恢复。
* **执行 `--apply` 前必须停止所有写入（维护窗口），并确认备份目录不在 Web 可访问位置。** 迁移不会自动修改 `config.php`；如使用 `--new-pass`，完成后需手动更新 `ENCRYPT_PASS`。
* 旧数据使用 RC4/AES-CTR（无完整性认证），迁移到 v2 后才具备篡改检测。详细备份与回滚步骤见 [备份、回滚与恢复](docs/recovery-runbook.md)。


## 旧版本升级
### 不保留数据
如无需保留xss数据，直接删除原平台，重新安装即可

### 保留数据
1. 备份数据
2. 删除原平台，重新安装xss平台，配置时，是否加密，加密密码与加密方式需要与以前一样（早期版本，加密方式选AES）
3. 复制原平台`DATA_PATH`，`MY_JS_PATH`，`JS_TEMPLATE_PATH`对应的目录，覆盖新平台的相应目录
4. 升级完成

注：

如果重新安装xss平台时，选择的手动安装，升级步骤如下

1. 备份数据
2. 删除原平台，重新安装xss平台，修改config.php配置，是否加密，加密密码与加密方式需要与以前一样（早期版本，加密方式写AES）
3. 如加密设置不同，先停止写入并备份，再用 `change_encrypt_pass.php --apply --backup-dir=...` 迁移，或手动将旧数据的加密设置对齐到 `config.php`
4. 修改config.php，修改是否加密，新密码，加密方式
5. 复制原平台`DATA_PATH`，`MY_JS_PATH`，`JS_TEMPLATE_PATH`对应的目录，覆盖新平台的相应目录
6. 升级完成

## 更新日志

版本号规则: `x.y.z` — x 重大架构变更 / y 功能新增 / z Bug修复。当前版本号以根目录 [VERSION](VERSION) 为准，完整变更记录见 [CHANGELOG.md](CHANGELOG.md)，发布与标签规范见 [发布流程](docs/release-process.md)。

- **v4.8.0 (2026-12-17)**：JS 模板/我的 JS 读写收敛到 `JsFileService`、统一名称校验、`LARGE_DATASET_WARN` 数据量提示，详见 [v4.8.0 发布说明](docs/releases/v4.8.0.md)。
- **v4.7.0 (2026-12-17)**：安全默认值（唯一 ID/认证加密 v2/模板版本管理默认开启）、`self-check.php` 与后台自检提醒、去 Flash 复制、维护策略与安全加固文档，详见 [v4.7.0 发布说明](docs/releases/v4.7.0.md)。
- **v4.6.0 (2026-12-17)**：JS 模板/我的 JS 版本管理（默认关闭）、历史查看与恢复、版本描述加密迁移衔接，详见 [v4.6.0 发布说明](docs/releases/v4.6.0.md)。
- **v4.5.0 (2026-12-17)**：现代密码散列（Argon2id/bcrypt）+ HTTPS 登录 v2，兼容旧版 32 位挑战应答；Cookie 安全属性增强，详见 [v4.5.0 发布说明](docs/releases/v4.5.0.md)。
- **v4.4.0 (2026-12-17)**：BLS2 认证加密（AES-256-GCM）双格式读取、`ENCRYPT_V2_ENABLE` 开关与 CLI 迁移/恢复工具，详见 [v4.4.0 发布说明](docs/releases/v4.4.0.md)。
- **v4.3.0 (2026-12-17)**：发布前校验脚本、GitHub Actions CI、依赖清单与 Payload 模板版本管理设计草案，详见 [v4.3.0 发布说明](docs/releases/v4.3.0.md)。
- **v4.2.0 (2026-10-30)**：记录完整性与兼容性修复（唯一记录 ID、嵌套参数、中文搜索、CSRF Token、保活逐跳校验等），详见 [v4.2.0 发布说明](docs/releases/v4.2.0.md)。
- **v4.1.0 (2026-08-04)**：架构接线、SSRF 防护、密码校验与导出安全加固。
- **v4.0.0 (2026-07-29)**：PHP 8.x 兼容、CSRF Token、多项目管理与分层架构。

## Pro版Roadmap
* [x] PHP 8.x 全面兼容
* [x] CSRF Token + Session固定防护
* [x] 多项目管理（独立标识/Token/日志）
* [x] 日志搜索、JSON/CSV导出
* [x] 数据统计API
* [x] 代码架构分层（Controller/Service/Storage）— 已完整接线
* [x] 部署方式 (phpStudy / Ubuntu / 自建Docker)
* [x] SSRF防护（keepsession URL白名单 + curl协议限制）
* [x] 密码哈希逻辑集中 + hash_equals 校验
* [x] api.php 上帝文件拆分（290行 → 31行路由层）
* [x] dio.php 去重（XSS记录函数迁移至FileStorage）
* [x] functions.php 胶水层移除
* [ ] Payload模板版本管理（设计草案见 [docs/payload-template-versioning.md](docs/payload-template-versioning.md)，尚未实现）

## 原项目TODO
* 支持SAE
* 多用户（SQL版本）
* WebSocket方式通知

## src目录说明

* static/js与static/css下的js与css文件已压缩
* 其中`jqxcore.js、jqxdata.js、jqxgrid.js、jqxgrid.columnsresize.js、jqxgrid.filter.js、jqxgrid.edit.js、jqxgrid.pager.js、jqxgrid.selection.js、jqxgrid.sort.js、jqxbuttons.js、jqxcombobox.js、jqxdropdownlist.js、jqxinput.js、jqxlistbox.js、jqxmenu.js、jqxscrollbar.js、jqxsplitter.js、jqxtabs.js、jqxtextarea.js、jqxtoolbar.js、jqxwindow.js`合并为`jqwidgets.min.js`
* css与js源文件移至src目录下，方便二次开发

## 特别说明
* 前端使用[Bootstrap](http://getbootstrap.com/)与[jQWidgets](http://www.jqwidgets.com/)开发，（原来用kendo UI，受限于商业许可，改用jQWidgets），`you can use jQWidgets for free under the Creative Commons Attribution-NonCommercial 3.0 License`, 但是不可用于商业用途，如需用于商业用途请购买授权
* 为实现jqxgrid不支持的功能，如固定表格高度实现row高度自动调节，修改了jQWidgets部分代码，具体修改部分可查看diff文件夹
* 使用纯真ip库的函数基于Discuz X3.1 function_misc.php上修改而来, 判断客户端操作系统与浏览器的脚本基于原作者@author  Jea杨写的php版本修改而来，后台整体布局借鉴Kendo UI 的demo NORTHWIND DASH
* js代码格式化使用[js_beautify](https://github.com/beautify-web/js-beautify)库
* js代码压缩采用jsmin.js
* js代码编辑器采用[ace](https://ace.c9.io)
* 安装脚本完全参考[wordpress](https://cn.wordpress.org/)的安装程序
* **Warning: 本工具仅允许使用在CTF比赛等学习、研究场景，严禁用于非法用途**

## 意见与建议

欢迎大家在使用过程中提出各种宝贵的意见和建议，以及各种bug，不胜感激
