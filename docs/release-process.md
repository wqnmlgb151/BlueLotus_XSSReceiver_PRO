# 发布流程与版本控制规范

生效日期：2026-12-17
适用范围：本仓库源码、发布标签与部署包。部署前后的备份和数据恢复仍以 [备份、回滚与恢复步骤](recovery-runbook.md) 为准。

## 1. 版本号与单一来源

- 版本号规则沿用 `README.md`：`x.y.z` — x 重大架构变更 / y 功能新增 / z Bug修复。
- 根目录 `VERSION` 是版本号的唯一权威来源，内容只有一行 `x.y.z`。
- 每次版本变更必须同步以下位置，并由发布脚本校验一致性：
  1. `VERSION`
  2. `README.md` 首行标题中的 `vX.Y.Z`
  3. `CHANGELOG.md` 对应版本条目
  4. `docs/releases/vX.Y.Z.md` 发布说明
  5. Git 标签 `vX.Y.Z`

## 2. 分支与提交规范

| 项 | 规范 |
|---|---|
| 主分支 | `master` 保持可发布状态，禁止强推、禁止删除 |
| 功能分支 | `feat/<scope>` / `fix/<scope>` / `docs/<scope>` / `refactor/<scope>`，短生命周期，合并后删除 |
| 发布分支 | 需要冻结候选版本时使用 `release/vX.Y.Z`，只接受修复与文档更新 |
| 提交格式 | Conventional Commits：`feat:`、`fix:`、`docs:`、`test:`、`refactor:`、`chore:`、`perf:`、`build:`；正文用中文说明变更与验证结果 |
| 发布提交 | `chore(release): vX.Y.Z`，与标签指向同一提交 |
| 标签 | annotated tag：`git tag -a vX.Y.Z -m "BlueLotus XSSReceiver Pro vX.Y.Z"` |
| 禁止提交 | `config.php`、`data/` 业务数据、`dist/` 打包产物、测试夹具、浏览器证据、真实密钥与 Cookie |

## 3. 发布前检查（必须执行）

1. 确认工作区干净，所有预期改动已提交。
2. 运行发布前校验与完整离线回归：

   ```powershell
   pwsh -File scripts/verify-release.ps1 -Php <PHP8可执行路径>
   pwsh -File tests/run.ps1 -Php <PHP8可执行路径>
   node tests/panel.js
   ```

   `verify-release.ps1` 自动检查版本号一致性、跟踪文件边界、全部 PHP 语法、运行 JS 产物一致性并运行离线回归；可用 `-SkipTests` / `-SkipSyntax` / `-SkipJsBuild` 只跑其中一部分。

3. 如修改了前端维护源文件（`src/js/`），重新构建运行产物并核对差异：

   ```powershell
   node scripts/build-panel.js
   ```

4. 如新增或修改 PHP 文件，运行语法检查（PHP 8.x）；`verify-release.ps1` 已包含逐文件 `php -l`。
5. 记录变更文件、验证命令与结果、已知限制；不得声称未执行的验收已通过。
6. 涉及数据格式、加密或认证变更时，必须先更新 `docs/recovery-runbook.md` 和发布说明中的升级/回退要求。

## 4. 发布顺序

1. 更新 `VERSION` 为 `X.Y.Z`。
2. 更新 `CHANGELOG.md`：将 `Unreleased` 内容归入 `[X.Y.Z] - YYYY-MM-DD`，并创建新的 `Unreleased` 段。
3. 新增 `docs/releases/vX.Y.Z.md`：主要变化、升级要求、验证与限制。
4. 更新 `README.md` 首行标题和相关升级说明（如需要）。
5. 提交发布改动：

   ```bash
   git add VERSION CHANGELOG.md README.md docs/
   git commit -m "chore(release): vX.Y.Z"
   ```

6. 在发布提交上打 annotated tag：

   ```bash
   git tag -a vX.Y.Z -m "BlueLotus XSSReceiver Pro vX.Y.Z"
   ```

7. 推送分支与标签：

   ```bash
   git push origin master
   git push origin vX.Y.Z
   ```

8. 从标签生成部署包并校验：

   ```powershell
   pwsh -File scripts/package-release.ps1 -Version X.Y.Z
   ```

   脚本会校验：`VERSION` 与 `-Version` 一致、工作区干净、标签存在且指向指定修订、`README.md` 标题与发布说明存在、包内不包含敏感文件和测试夹具。产物位于忽略的 `dist/`，包含 ZIP 与 `SHA256SUMS.txt`。

9. 创建 GitHub Release：附加 ZIP、`SHA256SUMS.txt` 和 `docs/releases/vX.Y.Z.md` 摘要。发布前确认 ZIP 的 SHA-256 与 `SHA256SUMS.txt` 一致。
10. 发布后记录标签、提交号、验证结果和回滚版本；生产部署验收按 `docs/recovery-runbook.md` 执行。

## 5. 回退原则

- 代码回退以已发布标签为基准，使用 `git revert` 或检出已验证的兼容版本，禁止直接强推改写历史。
- 启用唯一记录 ID 或更换加密配置后，不能直接回退到只识别旧格式的版本；回退边界见 `docs/recovery-runbook.md` 与 `docs/releases/v4.2.0.md`。
- 本地调试可用 `scripts/package-release.ps1 -AllowDirty` 打包，但该产物不得作为正式发布件。

## 6. 检查清单（发布前逐项勾选）

- [ ] `VERSION`、`README.md` 标题、`CHANGELOG.md`、`docs/releases/vX.Y.Z.md` 版本一致
- [ ] 工作区干净，发布提交与 `vX.Y.Z` 标签指向同一提交
- [ ] `tests/run.ps1`、`node tests/panel.js` 通过
- [ ] 前端源文件改动已重建运行产物（如有）
- [ ] 新增/修改 PHP 文件语法检查通过
- [ ] 发布说明包含升级要求、验证范围与回退边界
- [ ] 部署包敏感文件检查通过，`SHA256SUMS.txt` 已生成并校验
- [ ] 标签与分支已推送，GitHub Release 已创建（如适用）
