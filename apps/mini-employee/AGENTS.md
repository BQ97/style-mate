## 产品需求依据

功能开发以 [四大核心功能](../../四大核心功能.md) 为唯一产品需求依据。衣物识别、数字衣橱、AI 穿搭生成（含假人展示图）、虚拟试穿及其必要的身份、权限、图片和任务能力构成当前范围；其他功能须先与这四项核对，不能沿用已删除的旧计划扩大范围。

## 问题与 Bug 处理规则

用户每次提出新的问题或 Bug，必须先在本项目的 GitHub Issues 中创建 Issue，记录现象、预期行为和验收条件，再开始修复；已有对应 Issue 时先补充并关联该 Issue，不重复创建。修复完成后，补充或更新相关测试，运行适用的测试及项目合入门禁，并将修复内容和测试结果记录到 Issue。只有修复已验证、相关测试和门禁通过后，才能关闭 Issue；未通过或尚未验证时保持打开。

## 运行结果通知

每次代理运行结束后，必须调用全局命令 `barkcli` 发送 Bark 通知，说明本次任务中哪些事项已完成、哪些事项未完成，以及是否有任务等待手动审批。通知应使用清晰的标题和正文；可按需使用 `--group` 或 `--markdown`，例如：

```bash
barkcli --title "任务完成" --markdown $'# 运行结果\n- 已完成：...\n- 未完成：...\n- 等待手动审批：...'
```

即使任务失败、中断或需要手动审批，也必须发送通知，并明确标注对应状态。

# unibest 项目概览

基于 uniapp + Vue3 + TypeScript + Vite5 + UnoCSS 的跨平台开发框架,支持 H5、小程序、APP 多平台,无需 HBuilderX,命令行开发。

## 工程规范(Hermes)

详细规范唯一事实源在 [hermes/](./hermes/README.md),按场景取用:

| 场景 | 文档 |
|------|------|
| 架构:事实源与生成物、平台接缝、校验边界、目录分层 | [hermes/architecture.md](./hermes/architecture.md) |
| 代码:命名、SFC 结构、TS、状态、提交、合入门禁 | [hermes/conventions.md](./hermes/conventions.md) |
| 平台:差异决策树、条件编译速查、本项目差异点表 | [hermes/platforms.md](./hermes/platforms.md) |
| 请求:分层、错误四分类、401 双 token 策略 | [hermes/api.md](./hermes/api.md) |
| SOP:新页面/全局组件/分包/tabbar/hooks | [hermes/sop-new-page.md](./hermes/sop-new-page.md) |
| 性能:分包规则、包体积检查、编码侧规则 | [hermes/performance.md](./hermes/performance.md) |
| 发布:upload:mp、changesets、uvm、环境切换 | [hermes/release.md](./hermes/release.md) |

三条铁律(全文见 hermes/README.md):

1. **生成物不手改**:`src/pages.json`、`src/manifest.json`、`src/types/*.d.ts` 由 `*.config.ts` 生成,手改会被覆盖
2. **平台差异只用条件编译**:编译期能确定的不留运行时
3. **UI 优先原子类**:先 UnoCSS,再自定义 CSS

## AI 辅助 Skills

项目自带 `.agents/skills/`(信任项目后自动加载),按场景选用:

| Skill | 用途 |
|-------|------|
| uni-app | 框架文档参考:条件编译、生命周期、pages/manifest 配置;查官方文档优先用其推荐的 `search-docs-by-Uniapp-official` MCP 工具 |
| uniapp-project | 官方组件/API 集成细节与跨端兼容性 |
| uview-pro-vue3 | uView Pro 组件库参考(项目当前未安装该依赖,使用前先安装) |

## 核心配置文件

- [package.json](mdc:package.json) - 依赖和脚本
- [vite.config.ts](mdc:vite.config.ts) - 构建配置
- [pages.config.ts](mdc:pages.config.ts) - 路由配置(事实源)
- [manifest.config.ts](mdc:manifest.config.ts) - 应用清单(事实源)
- [uno.config.ts](mdc:uno.config.ts) - UnoCSS 配置

## 常用命令

```bash
pnpm dev          # H5
pnpm dev:mp       # 微信小程序
pnpm dev:app      # APP
pnpm build:mp     # 微信小程序生产构建
pnpm upload:mp    # 小程序上传(见 hermes/release.md)

# 合入前门禁(三条全过)
pnpm type-check && pnpm lint && pnpm test:run
```
