# Payload 模板版本管理

日期：2026-12-17
状态：**已实现（v4.6.0），默认关闭**
相关文档：[路线图](roadmap.md)、[备份、回滚与恢复](recovery-runbook.md)、[v4.6.0 发布说明](releases/v4.6.0.md)

## 1. 功能范围

- 覆盖「公共模板（`JS_TEMPLATE_PATH`）」与「我的 JS（`MY_JS_PATH`）」。
- 启用后，新增、修改、改名、恢复均保存可追溯版本（JS 内容 + 描述），管理页可查看历史版本内容并恢复。
- 仍使用现有 `{name}.js` / `{name}.desc` 布局与文件存储；不引入数据库、框架或队列。
- 开关 `TEMPLATE_VERSION_ENABLE` 默认 `false`；关闭时完全沿用原有逻辑，不创建版本目录。
- 旧条目不做批量迁移；启用后首次写入/恢复时自动捕获当前内容为 `legacy` 基础版本。

## 2. 配置

```php
define('TEMPLATE_VERSION_ENABLE', false); // 是否启用版本管理；默认关闭
define('TEMPLATE_VERSION_LIMIT', 20);     // 单条目最多保留的历史版本数（正整数，默认 20）
```

- 配置由 `install.php` 生成新配置时写入默认值；已有部署可手动在 `config.php` 添加。
- 历史数量超过上限时自动淘汰最旧版本及其快照文件。

## 3. 存储设计

版本数据位于 `DATA_PATH/template-versions/`（受 `data/.htaccess` 的 `deny from all` 保护，不通过静态 URL 访问）：

```text
DATA_PATH/template-versions/
  .lock                           # 写操作互斥锁（flock）
  template|myjs/
    {sha256(scope . "\0" . name)}/
      meta.json
      v-{version_id}.js           # 明文 JS 快照
      v-{version_id}.desc         # 经 Crypto 加密的描述快照
```

- `{version_id}`：`YYYYMMDD-HHMMSS-{8位十六进制}`，严格匹配 `\A[0-9]{8}-[0-9]{6}-[0-9a-f]{8}\z`。
- 条目名不直接拼接进版本目录路径；目录名由 scope + 名称哈希得到，`meta.json` 保存原始 `name`。
- `meta.json` 记录 `schema`、`scope`、`name`、`current_version` 与 `versions`（按时间倒序；含 `id`、`created_at`、`operation`、`js_bytes`、`desc_bytes`，改名为目标版本附加 `renamed_from`）。
- 操作类型：`legacy`（旧条目基线快照）、`create`、`modify`、`rename`、`restore`。
- `.desc` 快照始终通过 `Crypto` 加密（兼容 RC4/AES-CTR 旧格式与 `BLS2:` v2）；`EncryptionMigrationService` 会扫描 `template-versions/*/*/v-*.desc`，迁移、备份与恢复时一并处理。
- 写操作持有 `DATA_PATH/template-versions/.lock` 排他锁；快照、当前文件与元数据均通过同目录临时文件 + 原子替换写入（Windows 下重命名的短暂冲突会重试）。
- 写入失败时清理新快照并尽量恢复原当前文件，不更新 `meta.json`；元数据损坏时拒绝覆盖当前文件，读取返回空历史/空版本而不崩溃。

## 4. 行为语义

| 操作 | 行为 |
|---|---|
| 新增（`add`） | 新条目记录 `create`；若同名已存在则保留旧内容为历史版本并记录 `modify` |
| 修改（`modify` 同名） | 覆盖前先保存当前为新版本不丢失；追加 `modify` 版本 |
| 改名（`modify` 改名） | 目标名保存内容并记录 `rename`（含 `renamed_from`）；旧名当前文件与旧名历史目录按原删除语义清理 |
| 恢复（`restore`） | 将指定历史版本的 JS/描述写回当前文件，并追加一个新的 `restore` 版本（非破坏性，可再次恢复回去） |
| 删除（`del`） | 删除当前 `.js` / `.desc` 并同步清理该条目历史目录 |
| 清空（`clear`） | 清空当前 scope 的 `.js` / `.desc` 并清理该 scope 的版本目录；不影响另一 scope |
| 查看（`get_version`） | 返回指定版本的 JS 内容、描述明文、创建时间与操作类型；非法版本 ID/名称返回 `false` |

- 非法名称（含路径分隔符、`..`、非法字符、Windows 保留名等）与非法版本 ID 均被拒绝。
- 版本删除/清空不保留回收站；如需恢复已删除条目，依赖部署方备份。

## 5. API 与前端

沿用 `api.php?js_template_cmd=...` / `api.php?my_js_cmd=...`，所有请求继续要求登录会话与 `X-CSRF-Token`：

| 命令 | 参数 | 说明 |
|---|---|---|
| `history` | `name` | 返回版本列表（无历史/开关关闭返回 `[]`） |
| `get_version` | `name`、`version` | 返回 `{id, content, description, created_at, operation, is_current}`；非法返回 `false` |
| `restore` | POST `name`、`version` | 将历史版本恢复为当前内容，返回 bool |
| 现有命令 | 不变 | 开关启用时 `add/modify/del/clear` 自动记录/清理版本；`list/get` 保持原响应 |

- `api.php` 的 GET/POST 参数类型校验新增 `version`，数组值返回 HTTP 400。
- 前端：`admin.php` 在两个编辑面板增加历史版本下拉框与「查看」「恢复」按钮；`src/js/loadjstemplate.js`、`src/js/loadmyjs.js` 使用 `.text()` 安全填充版本选项并复用全局 `$.ajaxSetup` 的 CSRF 头；修改后已用 `node scripts/build-panel.js` 重建 `static/js/loadjstemplate.min.js`、`static/js/loadmyjs.min.js`。
- JS 路径解析统一由 `App\Service\JsFileService` 承担，兼容相对项目根与绝对路径配置；v4.8.0 起 `dio.php` 不再承载 JS 文件操作。

## 6. 测试

- `tests/template-versions.php`：覆盖新增/修改/改名/恢复/删除/清空、版本数上限淘汰、旧条目 `legacy` 快照、描述加密、非法名称与版本 ID、元数据损坏、缺失目录失败、控制器接线与 scope 隔离。
- `tests/encryption-migration.php`：覆盖版本目录 `.desc` 快照的扫描、迁移与恢复。
- `tests/panel.js`：覆盖源文件与运行产物中的历史 API 接线、`text()` 安全填充及管理页控件。
- `tests/web.mjs`：隔离 HTTP 夹具覆盖 `history` / `get_version` / `restore` 的 CSRF、会话与数组参数 400。

## 7. 备份与回滚

- 版本目录位于 `DATA_PATH` 下，随现有整套备份一并保留；恢复时与 `DATA_PATH` 一起恢复。
- 回退到 v4.5.0 或更早版本时，版本目录会被旧代码忽略，不影响当前 `.js` / `.desc`；可保留或手动移除。
- 关闭 `TEMPLATE_VERSION_ENABLE` 即可停止记录新历史；已有历史文件保留但不再更新。
