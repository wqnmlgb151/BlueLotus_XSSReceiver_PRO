# Payload 模板版本管理设计（草案）

日期：2026-12-17
状态：设计草案，**尚未实现**。
相关文档：[路线图](roadmap.md)、[备份、回滚与恢复](recovery-runbook.md)

## 1. 现状

- 公共模板存放在 `JS_TEMPLATE_PATH`（默认 `template/`），我的 JS 存放在 `MY_JS_PATH`（默认 `myjs/`）。
- 每个条目由 `{name}.js`（明文 JS）与 `{name}.desc`（经 `Crypto::encrypt` 加密的描述）组成；目录 `.htaccess` 仅允许访问 `.js` 文件。
- 读写函数集中在 `dio.php`：`load_js_content`、`save_js_content`、`save_js_desc`、`delete_js`、`list_js_name_and_desc`、`clear_js`。当前保存是直接 `file_put_contents` 覆盖，没有版本历史、没有原子写入、没有回滚。
- 入口：`api.php` → `App\Controller\JsFileController`（`JsTemplateController` / `MyJsController`）→ `dio.php`；前端为 `src/js/loadjstemplate.js`、`src/js/loadmyjs.js` 及其 `static/js/*.min.js` 运行产物。
- 改名通过 `modify` 时先删除旧文件再按新名保存，没有保留旧版本；清除操作删除目录内全部 `.js` 与 `.desc`。

## 2. 目标与非目标

**目标**

- 每次修改、改名、恢复保留可追溯版本；管理员可查看历史、读取历史内容并恢复。
- 完全兼容现有 `{name}.js` / `{name}.desc` 文件布局；不一次性改写历史文件。
- 继续使用文件存储，不引入数据库、框架或队列；沿用现有登录会话与 `X-CSRF-Token` 校验。
- 写入失败不破坏当前可用版本；恢复操作非破坏性，可再次回退。

**非目标**

- 不做多人协作/权限分级、在线 diff 合并、自动部署或跨主机同步。
- 不改变模板/我的 JS 的访问 URL 语义（仍通过 `template/{name}.js` 等直接访问当前版本）。
- 不在本阶段改造加密算法或描述文件格式。

## 3. 存储设计

### 3.1 位置

版本数据放在 `DATA_PATH` 下的独立目录（默认 `data/template-versions/`），保持 `template/` 与 `myjs/` 目录只暴露 `.js`，版本快照不通过静态路径访问：

```text
data/template-versions/
  template|myjs/
    {name_hash}/
      meta.json
      v-{version_id}.js
      v-{version_id}.desc
```

- `{name_hash}`：对条目名做稳定哈希（如 `sha256(scope . "\0" . name)`），避免中文/特殊字符与路径穿越；`meta.json` 内保存原始 `name` 供管理端显示。
- `{version_id}`：严格格式 `YYYYMMDD-HHMMSS-{8位十六进制}`，仅允许 `[0-9a-f-]`，用于文件名与 API 参数。
- `meta.json`：JSON 元数据，记录 `scope`、`name`、`current_version`、`versions` 数组（版本 ID、创建时间、描述哈希/长度、操作类型 `create|modify|rename|restore|delete`、可选备注）。描述正文沿用 `{version_id}.desc` 加密存储，不把明文描述写入元数据。

### 3.2 写入与原子性

- 新版本写入：先写同目录临时文件并校验长度/关闭结果，再原子重命名；失败时清理临时文件并记录固定日志，不更新 `meta.json` 的 `current_version`。
- 当前版本落盘沿用现有 `dio.php` 行为（本阶段可先保持直接写入；若引入原子替换，需同步 `load_js_content` 与测试，不隐藏失败）。
- 版本元数据更新同样使用临时文件 + 原子替换；并发修改以 `meta.json` 中的 `current_version` 做乐观检查，冲突返回失败而非静默覆盖。
- 每个条目的历史数量上限建议配置 `TEMPLATE_VERSION_LIMIT`（默认例如 20）；超出时淘汰最旧版本并记录日志。保留策略需在实现前确认。

### 3.3 与现有文件的兼容

- 读取当前内容仍以 `{name}.js` 为准；版本快照仅作为历史记录。
- 历史无版本的条目：首次修改/改名时，在覆盖前把原内容与描述保存为 `v-…` 基础版本，再写入新版本；读取接口对无 `meta.json` 的条目仍可用现有逻辑工作。
- 删除条目：默认保留历史版本并记录 `delete` 事件还是立即清理需确认（建议先保留，提供显式清理命令；`clear` 沿用现有“清空全部”语义并同步清理版本目录）。
- 功能开关建议 `TEMPLATE_VERSION_ENABLE`（默认 `false`，与 `UNIQUE_RECORD_ID_ENABLE` 的分阶段启用方式一致）；关闭时行为与当前版本完全一致，已有版本目录不被读取或修改。

## 4. API 设计（草案）

沿用 `api.php?js_template_cmd=...` 与 `api.php?my_js_cmd=...`，新增只读/恢复命令，全部要求登录会话与 `X-CSRF-Token`：

| 命令 | 方法/参数 | 行为 |
|---|---|---|
| `history` | GET/POST `name` | 返回该条目版本列表（版本 ID、时间、操作类型、大小），不返回完整内容 |
| `get_version` | GET/POST `name`、`version` | 返回指定版本的 JS 内容与描述；`version` 必须匹配严格 ID 格式 |
| `restore` | POST `name`、`version` | 将指定版本内容写回当前条目，并生成一个新的 `restore` 版本记录（非破坏性） |
| 现有命令 | 不变 | `list/add/modify/get/del/clear` 保持兼容；启用开关后在写操作时记录版本 |

- 名称校验沿用 `FILE_REGEX`；版本 ID 单独用 `^[0-9]{8}-[0-9]{6}-[0-9a-f]{8}$` 校验，非法值返回空/false，不泄露路径。
- 控制器新增参数类型校验（数组值返回 400 或拒绝），与 `api.php` 现有字段校验保持一致。
- 写命令继续使用 POST；`restore` 与 `modify` 一样需要 CSRF Token。
- 回包字段继续使用 `htmlspecialchars` 生成展示用 `*_abbr` 字段，不把未转义内容直接拼进页面。

## 5. 前端设计（草案）

- 公共模板 / 我的 JS 页在现有编辑器旁增加“历史版本”下拉与“查看/恢复”按钮；复用现有 jQWidgets/jQuery 交互。
- 恢复前显示确认提示；恢复成功后刷新列表、编辑器和描述。
- 撤销/回退：由于恢复会生成新版本，再次恢复旧版本即可回退，不需要单独的撤销接口。
- 修改 `src/js/loadjstemplate.js`、`src/js/loadmyjs.js` 后必须运行 `node scripts/build-panel.js` 更新 `static/js/*.min.js`，并补充 `tests/panel.js` 覆盖新增接线。

## 6. 安全与兼容边界

- 版本目录位于 `DATA_PATH`，依赖 `data/.htaccess` 的 `deny from all`；仍需确保版本文件不被直接 URL 访问。
- 版本元数据与描述继续受加密配置影响；密钥错误时历史描述无法解密的行为与现有描述一致。
- 不改变现有 API 的权限边界：仍为单管理员后台；项目 Token 不作为模板权限。
- 恢复/修改/删除均为破坏性写操作：沿用 CSRF + 登录会话校验；写入失败返回明确失败，不吞掉错误。
- 备份要求：引入版本目录后，`docs/recovery-runbook.md` 的备份清单需补充 `DATA_PATH` 下的版本目录；回滚到旧版本代码前需确认旧代码忽略该目录（仅新增目录，不应影响旧代码读取）。

## 7. 实施前需确认的问题

1. 是否启用功能开关，默认 `false` 还是直接启用？
2. 单条目历史版本数量上限与淘汰策略（按数量还是按时间）？
3. 删除条目时是否保留历史版本？`clear` 是否同时清空历史？
4. 是否需要版本备注/操作者字段（当前为单管理员，可只记时间与操作类型）。
5. 是否需要在线 diff 展示（本草案未包含）。

## 8. 测试计划（实现阶段）

- CLI 测试：`FileStorage` 风格的单测覆盖版本创建、修改、改名、恢复、删除/清空、上限淘汰、非法名称与版本 ID、元数据损坏、写入失败不覆盖当前版本。
- 兼容测试：未启用开关时现有 `JsFileController` 行为与产物不变；启用后旧条目首次修改生成基础版本。
- 回归：`tests/run.ps1`、`node tests/panel.js`、隔离 HTTP 夹具中的 CSRF 与登录会话验证。
- 浏览器/隔离环境验证按 `docs/maintenance-boundaries.md` 的流程补充页面操作验证。
