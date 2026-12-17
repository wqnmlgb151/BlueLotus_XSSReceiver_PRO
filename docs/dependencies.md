# 依赖清单与升级评估

日期：2026-12-17
依据：仓库内文件头、版本字段与许可证文本（未联网查询最新版本或漏洞状态）。
相关文档：[维护边界与依赖](maintenance-boundaries.md)、[路线图](roadmap.md)

本清单只用于评估范围与兼容风险，**不表示已升级，也不对是否存在已知漏洞作结论**。升级任一组件前，须另行核对上游发布说明、许可证与权威漏洞源，并完成对应回归。

## 1. 前端库

| 组件 | 本地版本 | 本地文件 | 许可证 | 用途与耦合 | 升级注意 |
|---|---|---|---|---|---|
| jQuery | 1.11.1 | `static/js/jquery.min.js`、`src/js/jquery.min.js` | MIT | 后台交互基础；Bootstrap 3、jQuery UI、jQWidgets 均依赖 | 1.x 与现代插件/API 差异大；需同步评估所有插件与自定义脚本 |
| jQuery UI | 1.10.4 | `static/js/jquery-ui.min.js`、`src/js/jquery-ui.min.js` | MIT | 旧交互组件 | 与 jQuery 1.x 绑定；需确认实际页面使用点后再决定替换或移除 |
| Bootstrap | 3.1.1 | `static/js/bootstrap.min.js`、`src/css/bootstrap.min.css`、`static/css/bootstrap.min.css` | MIT | 布局、标签页、模态框样式与脚本 | 3.x → 4/5 为破坏性升级，需同步改 HTML/class 与 JS 初始化 |
| Font Awesome | 4.0.3 | `src/css/font-awesome.css`、`static/css/font-awesome.min.css` | CSS MIT / 字体 SIL OFL 1.1 | 图标字体 | 图标名与字体文件需成套替换 |
| jQWidgets | 3.9.0 (2015-Oct) | `src/js/jqx*.js`、`static/js/jqwidgets.min.js`、`diff/` | CC BY-NC 3.0，商业用途需单独授权 | 后台表格、树、标签页、弹窗等主要组件 | 含仓库内自定义修改（`diff/`）；非商业授权限制沿用 README 说明；升级前需核对许可证并复现定制修改 |
| Ace | 1.2.3 | `src/js/ace.js`、`static/js/ace.js`、mode/theme/worker 配套文件 | 以源文件上游许可为准（升级时复核） | JS 编辑器 | mode、theme、worker 文件需配套升级 |
| ZeroClipboard | 2.3.0-beta.1 | `src/js/ZeroClipboard.min.js`、`static/js/ZeroClipboard.min.js`（v4.7.0 起**不再加载/已废弃**） | MIT | 原复制 JS 地址（Flash 方案） | 已由浏览器 Clipboard API + `execCommand('copy')` 回退替代；旧文件仅保留作历史参考，不再引入依赖 |
| js_beautify | 文件头标注 2007-2013 | `src/js/beautify.js`、`static/js/beautify.min.js` | MIT | 编辑器格式化 | 需验证产物与编辑器调用兼容 |
| JSMin | 2006-08-31 | `src/js/jsmin.js`、`static/js/jsmin.min.js` | 文件头 MIT 风格许可（Douglas Crockford / Franck Marcia） | 编辑器压缩与 `scripts/build-panel.js` 构建 | 构建脚本依赖其输出；替换会改变 minified 产物，需重新验收 |
| XSSOR `js_encode` | 仓库移植版 | `src/js/js_encode.js`、`static/js/js_encode.min.js` | 文件头仅注明来源 `evilcos/xssor` 与移植修改，未附许可证文本 | XSSOR 编解码工具 | 升级/替换前需确认上游许可证；不得直接覆盖移植改动 |

## 2. 后端依赖

| 组件 | 本地版本 | 本地文件 | 许可证 | 用途与耦合 | 升级注意 |
|---|---|---|---|---|---|
| PHPMailer | 5.2.22（含本仓库 PHP 8 语法补丁） | `PHPMailer/`（`class.phpmailer.php` 等） | LGPL 2.1（`PHPMailer/LICENSE`） | 邮件通知（`mail.php`） | 已移除 `PHPMailerAutoload.php` 的 `__autoload()` 回退并修正 `extras/htmlfilter.php` 花括号偏移；5.x 与 6.x 命名空间/API 不兼容，升级需同步修改调用方并回归 SMTP 配置与发送失败提示；保留 LGPL 文本 |
| PHP 运行时 | 最低 8.0；本地验证 8.2.29 | 全部入口与 `app/` | — | 运行环境 | `keepsession.php` 需要 cURL 扩展；`IPLocator` 使用 iconv；文件存储依赖 `link`/`rename` 原子操作 |
| CLI 测试工具 | PHP 8.x、Node.js、PowerShell 7 | `tests/`、`scripts/` | — | 回归与发布校验 | 不属于运行依赖；CI 使用 Ubuntu + PHP 8.0/8.2 + Node 20 |

## 3. 升级策略

**定位声明**：本项目定位为单人 CTF/学习工具，采用依赖冻结策略（见 [项目定位与维护策略](maintenance-policy.md)）；除安全修复阻塞外不批量升级旧前端栈与 PHPMailer。

1. **不批量升级**：前端库、PHPMailer 与编辑器组件分别评估、分别提交、分别验证。
2. **文档先行**：每个组件升级前记录目标版本、许可证变化、兼容风险、回退方式和验证命令。
3. **运行产物同步**：涉及 `src/` 的修改必须运行 `node scripts/build-panel.js`，并提交 `static/` 产物。
4. **验证基线**：执行 `tests/run.ps1`，必要时按 [维护边界](maintenance-boundaries.md) 的隔离 HTTP/浏览器复现流程补充页面验证。
5. **许可证复核**：jQWidgets（非商业授权）、PHPMailer（LGPL）、XSSOR 移植代码属于需重点确认项。
6. **漏洞核查**：不凭记忆或非权威渠道给组件定漏洞结论；升级触发时按权威源（厂商公告 / NVD / GitHub）复核并记录。
