# 单人 CTF 部署安全加固指南

日期：2026-12-17
适用范围：单人自托管 CTF/学习场景。与 [维护策略](maintenance-policy.md)、[备份与恢复](recovery-runbook.md) 配套。

## 1. 新安装的安全默认值

`install.php` 与 `config-sample.php` 的新安装默认值：

- `UNIQUE_RECORD_ID_ENABLE = true`：避免同秒请求覆盖记录。
- `ENCRYPT_V2_ENABLE = true`：新写入使用 `BLS2:` AES-256-GCM 认证加密；安装前检测 OpenSSL AES-256-GCM，不支持则拒绝安装。
- `TEMPLATE_VERSION_ENABLE = true`：模板/我的 JS 保留版本快照（默认上限 20）。
- 安装器拒绝默认管理员密码 `bluelotus`、默认/过短加密口令，并要求替换示例配置中的占位口令。
- 现代密码哈希（Argon2id/bcrypt）登录需要 HTTPS；HTTP 测试环境可显式使用旧哈希或可信 TLS 反向代理。

**已有部署不会被自动修改**；升级后请运行 `php self-check.php` 查看告警并按需调整 `config.php`。

## 2. 数据目录保护

`DATA_PATH` 存放采集记录、封禁 IP 列表、JS 描述和模板版本快照，必须禁止直接 Web 访问。

- **推荐**：把 `DATA_PATH` 配置到 Web 根目录（`DOCUMENT_ROOT`）之外，例如 `/var/lib/bluelotus-data`。
- 若必须在 Web 根目录内：
  - Apache：保留 `data/.htaccess` 的 `Options -Indexes` + `deny from all`；
  - nginx：配置 `location ^~ /data/ { deny all; }` 等拒绝规则；
  - IIS：配置请求筛选或 `web.config` 隐藏段；
  - 确保服务器不允许下载/执行该目录下文件。
- 模板/我的 JS 目录保持 `template/.htaccess`、`myjs/.htaccess`（仅允许 `.js`）；非 Apache 服务器需配置等价规则。
- `php self-check.php` 与后台顶部横幅会检测数据目录是否位于 Web 根目录内，以及 `.htaccess` 是否存在拒绝规则。

## 3. 自检命令与后台提醒

```powershell
php self-check.php          # 人类可读输出，有 WARN 退出码 1
php self-check.php --json   # 机器可读 JSON
```

检查项覆盖：PHP 版本、唯一记录 ID、加密与 v2 开关、AES-GCM 可用性、加密口令强度（不回显实值）、后台密码是否为现代哈希、版本管理、数据目录位置、`.htaccess` 拒绝规则、可信代理/XFF/保活提示。

管理后台登录后顶部会显示 `安全自检提醒` 横幅（只读，不输出任何密钥或哈希）。

## 4. 其他建议

- 开发/演示 HTTPS 可用本机反代或内网证书；生产不要把明文管理密码暴露在 HTTP 上。
- `AUTH_TRUST_X_FORWARDED_PROTO` 仅在可信 TLS 反向代理之后开启；`XFF_ENABLE` 同理。
- `KEEP_SESSION` 会按白名单向目标发起请求，保持 `KEEP_SESSION_ALLOWED_HOSTS` 最小化。
- 定期导出归档并清理旧记录；记录数达到 `LARGE_DATASET_WARN`（默认 2000）时后台会提示。
- 备份整套 `config.php` + 数据目录（含 `template-versions/`），并按 `docs/recovery-runbook.md` 演练恢复。
