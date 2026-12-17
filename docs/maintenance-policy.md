# 项目定位与维护策略

日期：2026-12-17
适用版本：`v4.7.0` 起

## 1. 定位

BlueLotus_XSSReceiver_PRO 定位为**单人自托管的 CTF / 安全学习 XSS 接收与分析工具**：

- 单管理员、单部署实例、文件存储、无需数据库。
- 优先目标：开箱安全默认值合理、部署可自检、数据可备份恢复、离线回归稳定。
- 主要用户：CTF 出题/参赛者、安全学习者、个人实验环境。

## 2. 非目标

以下方向不作为路线图承诺，相关需求应评估独立项目或分支：

- 多用户、多租户、团队协作与细粒度权限。
- SQL/NoSQL/Redis 数据库迁移、分布式架构、水平扩展。
- WebSocket 实时推送、消息队列、大规模索引/分页平台。
- 官方 Docker 镜像与自动化生产部署编排（可自行编写 Dockerfile）。
- 前端框架整体重写（React/Vue 等）。

## 3. 维护策略

1. **安全修复优先**：涉及认证、加密、路径、CSRF、SSRF、权限的缺陷优先处理并补回归测试。
2. **依赖冻结**：jQuery 1.11.1、Bootstrap 3.1.1、jQuery UI 1.10.4、jQWidgets 3.9.0、Ace 1.2.3、PHPMailer 5.2.22 等历史依赖不批量升级；仅在出现明确可利用缺陷或兼容阻塞时单独评估、单独发布。
3. **ZeroClipboard 停用**：v4.7.0 起后台不再加载 `ZeroClipboard.min.js`（Flash 已消亡）；复制 JS 地址使用浏览器 Clipboard API + `document.execCommand('copy')` 回退。旧文件保留但视为废弃。
4. **许可提醒**：jQWidgets 3.9.0 为 CC BY-NC 3.0（商业使用需授权）；PHPMailer 5.x 为 LGPL 2.1；商业使用前自行核对许可证。
5. **功能克制**：新增功能须明确服务于单人 CTF 场景，并保持文件存储与现有入口兼容；不接受为“看起来像平台”而引入的复杂度。
6. **发布纪律**：每个版本仍按 `docs/release-process.md` 更新 `VERSION`、`CHANGELOG.md`、发布说明，运行 `tests/run.ps1` 与 `scripts/verify-release.ps1`，打标签、打包并创建 GitHub Release。
7. **容量边界**：推荐单人 CTF 数据量 ≤ 2000 条；超过时后台提示，10k 级全量扫描性能数据见 `docs/performance-baseline.json`，不承诺实时响应。

## 4. 安全默认值策略

- 新安装通过 `install.php` / `config-sample.php` 默认开启唯一记录 ID、认证加密 v2、模板版本管理。
- 已部署实例的 `config.php` 不会被自动改写；升级后运行 `php self-check.php` 或查看后台 `安全自检提醒` 横幅，按 [安全加固指南](security-hardening.md) 手动调整。
