# 后续演进路线图

编制日期：2026-12-17
基线版本：`v4.8.0`
相关文档：[版本控制与发布流程](release-process.md)、[优化计划与验收](optimization-plan.md)、[维护边界与依赖](maintenance-boundaries.md)、[依赖清单与升级评估](dependencies.md)、[备份、回滚与恢复](recovery-runbook.md)

本路线图只描述后续阶段与进入条件，不替代各阶段的独立设计与验收记录。未满足进入条件的工作不提前合入发布。

## Phase 0：版本控制规范化（已完成，v4.3.0）

- 根目录 `VERSION` 作为版本号单一来源（当前 `4.3.0`）。
- `CHANGELOG.md` 作为统一变更记录，`docs/releases/vX.Y.Z.md` 保留每版升级说明。
- `docs/release-process.md` 固化分支、提交、标签、发布包与回退流程。
- `scripts/package-release.ps1` 校验版本号、工作区、标签、发布说明与文档一致性。

## Phase 1：工程质量与可维护性（v4.3.0，已完成）

进入条件：Phase 0 已完成；确认是否需要引入 CI。

- [x] 依赖升级评估：[依赖清单与升级评估](dependencies.md)，不直接批量升级。
- [x] 发布前校验自动化：`scripts/verify-release.ps1`（版本一致性、敏感文件、PHP 语法、JS 产物、回归）。
- [x] GitHub Actions CI：Ubuntu + PHP 8.0/8.2 + Node 20 运行现有回归与发布一致性检查。
- [x] Payload 模板版本管理设计与实现：[payload-template-versioning.md](payload-template-versioning.md)（v4.6.0 交付）。
- [ ] 基础 Dockerfile：可选，待确认 PHP 扩展、目录权限模型与非官方镜像说明后另行评估。
- 约束：不改变文件存储架构、现有入口与加密格式。

## Phase 2：安全格式演进（已完成，v4.4.0 / v4.5.0）

进入条件：Phase 1 完成；完成独立设计评审；生产配置和业务数据可备份并演练恢复。

- [x] 认证加密迁移（v4.4.0）：`BLS2:` AES-256-GCM 双格式读取、`ENCRYPT_V2_ENABLE` 开关、`change_encrypt_pass.php` dry-run/备份/原子迁移/恢复工具。
- [x] 现代密码散列迁移（v4.5.0）：Argon2id/bcrypt `PASS`、HTTPS 登录 v2、旧版 32 位挑战应答兼容、`AUTH_TRUST_X_FORWARDED_PROTO` 可信代理判定。
- [x] JS 模板/我的 JS 版本管理（v4.6.0）：`TEMPLATE_VERSION_ENABLE` 开关、`TEMPLATE_VERSION_LIMIT`、快照/恢复/删除清理、前端历史 UI、版本描述加密迁移衔接。
- [ ] 唯一记录 ID 默认值保持不变，待真实部署验证后再单独评估是否默认开启。
- 未执行真实生产迁移、密钥更换或 TLS 反向代理部署验收，由部署方按恢复文档实施。

## Phase 2.5：单人 CTF 定位补强（v4.7.0 / v4.8.0，已完成）

定位声明与维护策略见 [maintenance-policy.md](maintenance-policy.md)，安全加固说明见 [security-hardening.md](security-hardening.md)。

- [x] 新安装安全默认值（v4.7.0）：唯一记录 ID、认证加密 v2、模板版本管理默认开启；拒绝默认密码/弱口令；AES-GCM 预检。
- [x] 只读安全自检（v4.7.0）：`self-check.php` CLI 与后台告警横幅，检测数据目录位置与 `.htaccess`。
- [x] 去除 Flash 依赖（v4.7.0）：移除 ZeroClipboard，复制 JS 地址改用 Clipboard API + 回退。
- [x] 定位与依赖治理（v4.7.0）：维护策略、依赖冻结、非目标清单。
- [x] 服务收敛与规模护栏（v4.8.0）：JS 文件读写收敛到 `JsFileService`、统一名称校验、`LARGE_DATASET_WARN` 后台提示。

## Phase 3：性能与规模化（按预算触发，暂不启动）

进入条件：真实数据规模、P95 延迟、峰值内存与导出语义预算已确认；单人 CTF 场景优先通过 `LARGE_DATASET_WARN` 提示与归档控制数据量。

- 仅在确有需要时选择分页、可重建索引、统计缓存或导出流式化中的最小方案。
- 在此之前不预设数据库迁移、WebSocket 或复杂缓存系统。

## 不纳入当前路线的事项

- 多用户 / 多租户 / SQL 版本：明确非目标，见 [maintenance-policy.md](maintenance-policy.md)。
- WebSocket 实时通知、分布式/队列化架构、官方 Docker 镜像。
- 前端框架整体重写。
- SAE 分支：沿用上游分支说明，不在本路线内合并。
- 对真实生产环境执行部署、密钥迁移或批量重加密：由部署方按恢复文档操作，不在仓库内自动执行。
