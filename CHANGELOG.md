# 更新日志

本文件记录所有值得注意的变更。版本号规则：`x.y.z` — x 重大架构变更 / y 功能新增 / z Bug修复。当前版本号以根目录 [VERSION](VERSION) 为准；发布流程见 [docs/release-process.md](docs/release-process.md)，每个版本的升级说明见 `docs/releases/`。

## [Unreleased]

暂无。

## [4.8.0] - 2026-12-17

发布说明：[docs/releases/v4.8.0.md](docs/releases/v4.8.0.md)

### Added

- 新增 `LARGE_DATASET_WARN`（默认 `2000`，`0` 关闭）：统计接口返回 `large_dataset` / `dataset_warning`，后台展示数据量提示；`config-sample.php`、`install.php` 同步。
- 新增 `app/Helper/JsName.php` 与 `app/Service/JsFileService.php`，统一 JS 条目名称校验与当前文件读写/删除/清空逻辑。
- 新增 `tests/js-files.php`、`tests/dataset-warning.php` 并纳入 `tests/run.ps1`。

### Changed

- `JsFileController` 全部命令改为经 `JsFileService` / `TemplateVersionService` 处理，不再调用 `dio.php` 全局 JS 函数；`TemplateVersionService` 复用 `JsName::isValid()`。
- `dio.php` 精简为封禁 IP 列表读写与兼容常量 `FILE_REGEX`（指向 `JsName::REGEX`）；保留相对/绝对路径 `js_uri` 语义。
- `docs/maintenance-boundaries.md` 补充单人 CTF 容量提示与 `LARGE_DATASET_WARN` 说明；更新路线图、恢复文档与发布说明。

## [4.7.0] - 2026-12-17

发布说明：[docs/releases/v4.7.0.md](docs/releases/v4.7.0.md)

### Added

- 新增 `app/Helper/SecurityAudit.php` 与根目录 `self-check.php`（CLI-only，`--json` 可选）：只读检测唯一 ID、加密 v2、AES-GCM 可用性、口令强度、现代密码哈希、数据目录是否位于 Web 根目录、`.htaccess` 拒绝规则、可信代理/保活提示，不输出任何密钥或哈希实值。
- 管理后台顶部新增只读「安全自检提醒」横幅。
- 新增 `docs/security-hardening.md`、`docs/maintenance-policy.md`，明确单人 CTF 定位、非目标与依赖冻结策略。

### Changed

- 新安装默认值收紧：`install.php` 与 `config-sample.php` 默认启用 `UNIQUE_RECORD_ID_ENABLE`、`ENCRYPT_V2_ENABLE`、`TEMPLATE_VERSION_ENABLE`；安装器预检 AES-256-GCM，拒绝默认密码 `bluelotus` 与默认/过短加密口令，接受绝对路径配置并在数据目录位于 Web 根目录内时提示。
- `config-sample.php` 加密口令占位改为 `CHANGE_ME_STRONG_PASSPHRASE`，注释强调部署前替换密码与运行自检。
- 后台移除 ZeroClipboard（Flash）加载；`src/js/loadjstemplate.js`、`src/js/loadmyjs.js` 及对应 minified 产物改用 `navigator.clipboard.writeText` + `document.execCommand('copy')` 回退，并提示复制成功/失败。
- `docs/dependencies.md` 标记 ZeroClipboard 废弃并加入冻结策略；`docs/roadmap.md` 移除多用户/SQL 等非目标并新增 Phase 2.5。

## [4.6.0] - 2026-12-17

发布说明：[docs/releases/v4.6.0.md](docs/releases/v4.6.0.md)

### Added

- 新增 `TemplateVersionService`：为公共模板与我的 JS 保存可追溯版本（`legacy`/`create`/`modify`/`rename`/`restore`），支持查看、非破坏性恢复、上限淘汰、删除/清空清理、`flock` 写锁与原子写入。
- 新增配置 `TEMPLATE_VERSION_ENABLE`（默认 `false`）与 `TEMPLATE_VERSION_LIMIT`（默认 `20`）；`install.php` 生成配置同步包含。
- 模板/我的 JS API 新增 `history`、`get_version`、`restore` 命令；`api.php` 新增 `version` 参数类型校验，数组返回 400。
- 管理页新增历史版本下拉与「查看」「恢复」控件；`loadjstemplate.js`、`loadmyjs.js` 及运行产物同步更新。
- 新增 `tests/template-versions.php`；扩展 `tests/encryption-migration.php`、`tests/panel.js`、`tests/web.mjs` 覆盖版本描述加密迁移、前端接线与 HTTP 接口。
- 新增 `docs/payload-template-versioning.md` 实现文档与 `docs/releases/v4.6.0.md`。

### Fixed

- `dio.php` 的 JS 目录解析兼容绝对路径配置（`JS_TEMPLATE_PATH` / `MY_JS_PATH`），并保持相对配置的原 `js_uri` 行为。

## [4.5.0] - 2026-12-17

发布说明：[docs/releases/v4.5.0.md](docs/releases/v4.5.0.md)

### Added

- `PasswordHasher` 支持现代密码散列：`hash()` 优先 Argon2id，环境不支持时回退 bcrypt；提供 `isModernHash`、`verifyModern`、`verify`、`needsRehash`，保留 `legacyHash` 与 `verifyChallenge` 兼容旧配置。
- `login.php` 按 `PASS` 格式自动选择登录协议：现代哈希走 HTTPS 方式的 `password_verify` 登录，旧版 32 位哈希保持原挑战应答与 `login.min.js`。
- 新增 `AUTH_TRUST_X_FORWARDED_PROTO`（默认 `false`）配置与 `Request::isHttps()`，仅显式开启时信任可信 TLS 反向代理的 `X-Forwarded-Proto: https`。
- 登录与会话入口在 HTTPS 下设置 `session.cookie_secure`，并设置 `SameSite=Lax`。
- 新增 `tests/password.php`；隔离 HTTP 测试 `tests/web.mjs` 覆盖现代哈希登录、纯 HTTP 拒绝与 HTTPS 代理头通过。

### Changed

- `install.php` 新安装生成现代密码哈希并输出 `AUTH_TRUST_X_FORWARDED_PROTO` 配置；`config-sample.php` 保留旧版哈希示例以兼容 HTTP 本地快速开始，并补充现代哈希生成说明。
- `tests/prepare-web.ps1` 夹具启用可信代理协议配置以在回环 HTTP 测试现代登录。

## [4.4.0] - 2026-12-17

发布说明：[docs/releases/v4.4.0.md](docs/releases/v4.4.0.md)

### Added

- 新增 `BLS2:` 认证加密格式（AES-256-GCM，HKDF 派生密钥，随机 salt/nonce），读取自动兼容无加密、RC4、AES-CTR 旧格式。
- 新增可选配置 `ENCRYPT_V2_ENABLE`（默认 `false`）控制新写入是否使用 v2；`install.php` 生成的配置同步包含该项。
- 新增 `app/Service/EncryptionMigrationService.php`，提供扫描、dry-run、备份清单、原子迁移、断点续跑与恢复能力。
- 新增测试 `tests/crypto-v2.php`、`tests/encryption-migration.php`，覆盖篡改检测、混合格式迁移、密码轮换、失败处理与恢复哈希校验。

### Changed

- `change_encrypt_pass.php` 重写为仅命令行工具：`--dry-run` / `--apply --backup-dir=...` / `--restore --backup-dir=...`；移除非命令行访问与旧版位置参数写法，不再静默覆盖。
- `Crypto` 区分“解密失败”和“空明文”，`FileStorage` 与 `dio.php` 在加解密失败时返回失败并记录固定日志，不写入损坏或空密文。
- `install.php` 的旧格式重加密辅助函数统一调用 `Crypto` 实现，避免重复算法逻辑。

## [4.3.0] - 2026-12-17

发布说明：[docs/releases/v4.3.0.md](docs/releases/v4.3.0.md)

### Added

- 新增 `scripts/verify-release.ps1`：自动检查版本号一致性、敏感文件边界、PHP 语法、运行 JS 产物与离线回归。
- 新增 GitHub Actions CI（Ubuntu、PHP 8.0/8.2、Node 20）运行现有离线回归与发布一致性检查。
- 新增 [依赖清单与升级评估](docs/dependencies.md) 与 [Payload 模板版本管理设计草案](docs/payload-template-versioning.md)。
- 新增 `VERSION`、`CHANGELOG.md`、路线图与发布流程文档，版本控制规范化。

### Changed

- `scripts/package-release.ps1` 从 `VERSION` 读取版本并校验工作区、标签、README 标题与发布说明；部署包包含 `VERSION` 与 `CHANGELOG.md`。
- `README.md` 更新日志改为指向统一变更记录；文档索引补充路线图、发布流程、依赖清单与设计草案。

### Fixed

- 修复 PHPMailer 5.2.22 捆绑文件中 PHP 8 不再支持的 `__autoload()` 回退与花括号偏移访问，使 `mail.php` 及全部 PHP 文件通过 PHP 8 语法检查。

## [4.2.0] - 2026-10-30

发布说明：[docs/releases/v4.2.0.md](docs/releases/v4.2.0.md)

### Added

- 可选唯一记录 ID（秒级时间加 128 位随机后缀），新旧 ID 双格式兼容读取、查询、删除、统计、通知和 CSV 导出。
- 增加离线 CLI 回归、隔离 HTTP/浏览器复现脚本、可复现的 JS 构建脚本、性能基线和恢复文档。
- 增加 `scripts/package-release.ps1` 发布打包与 `SHA256SUMS.txt` 校验。

### Changed

- 记录写入使用同目录临时文件完成原子发布；创建使用排他发布，冲突返回失败。
- 嵌套请求参数递归处理并限制嵌套深度；中文搜索按 Unicode 匹配。
- 项目筛选、搜索、统计与导出路径统一；API 对非法参数类型返回 400。
- 保活按协议、主机和端口逐跳校验，非默认端口白名单改用 `host:port`。

### Fixed

- 修复读取记录时回写归属地的副作用，以及写入失败不可见的问题。
- 修复 AES 全局查找表作用域与 PHP 8.2 数值转换警告，保持旧密文格式兼容。
- 修复 HTML 实体与中文搜索、损坏记录字段类型处理等问题。

### Security

- API 统一校验会话与 `X-CSRF-Token`，移除 Referer 回退；管理页三个数据适配器和导出请求同步携带 Token。
- 缺少 cURL 扩展时保活返回 503，不再暴露内部错误。

## [4.1.0] - 2026-08-04

- 架构接线：`app/Service` + `app/Storage` 接入运行时，`api.php` 拆分为路由层与 4 个 Controller，移除 `functions.php` 胶水层。
- `keepsession.php` 增加 URL 白名单、cURL 协议限制、重定向逐跳校验与 CRLF 注入防护。
- 登录密码哈希逻辑集中至 `PasswordHasher`，校验改用 `hash_equals`，随机数改用 `random_bytes`。
- CSV 导出增加公式注入防护；`.gitignore` 加固 `config.php` 与 `data/`。

## [4.0.0] - 2026-07-29

- PHP 8.x 全面兼容，移除废弃语法。
- 增加 CSRF Token 防护、Session 固定防护与安全响应头（`waf.php`）。
- 增加多项目管理（独立标识 / Token / 日志）、日志搜索、JSON/CSV 导出与统计 API。
- 完成 Controller / Service / Storage 分层。
- 支持 phpStudy / Ubuntu / 自建 Docker 部署说明；修复 SSRF 与密码校验。
