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

# AGENT.md

## 项目定位

- 技术栈：Vue 3 + TypeScript + Vite + Naive UI
- 包管理器：pnpm
- 目标：作为后台管理模板继续做业务开发与二次定制

## 关键文件

- [package.json](package.json)：项目依赖与开发命令
- [src](src)：业务页面、组件、状态和路由
- [build](build)：构建辅助脚本与 Vite 插件
- [public](public)：静态资源
- [types](types)：全局类型声明
- [README.md](README.md)：项目使用说明

## 开发约定

### 基础规范

- Vue 页面与组件统一使用 Composition API + script setup + TypeScript + tailwindcss
- 业务页优先复用现有组件，避免重复造轮子
- 保持最小必要改动，不做无关重排

### 列表页标准

- 页面结构统一：n-card + BasicForm + BasicTable + TableAction
- 查询区统一使用 BasicForm 注册模式：@register + @submit + @reset
- 表格统一使用 BasicTable，至少包含 columns、request、row-key、actionColumn、ref
- 脚本统一采用 `const table: ITableActions<T> = { ... }` 管理 columns、action、request、reload
- 远程查询统一在 loadDataTable 合并参数：`{ ...getFieldsValue(), ...res, ...业务固定参数 }`
- 宽表统一计算 scrollX：columns.width 累加 + actionColumn.width
- 样式优先使用 tailwindcss；确有特殊样式需求时，允许在组件内使用 scoped css

### 自动导入规范

- 以 [build/vite/plugin/index.ts](build/vite/plugin/index.ts) 为唯一配置来源
- [components.d.ts](components.d.ts) 与 [auto-imports.d.ts](auto-imports.d.ts) 为生成文件，禁止手改
- render、h、JSX 中使用的符号属于脚本作用域，只能依赖 AutoImport 或显式 import
- 修改自动导入配置后必须重启 `vp dev`

## 目录约定

- [src/api](src/api)：接口调用层，仅放请求封装
- [src/views](src/views)：页面编排与交互逻辑
- [src/components](src/components)：可复用业务组件
- [src/store](src/store)：全局状态与跨页面状态
- [src/router/modules](src/router/modules)：按业务模块拆分的路由定义
- [src/utils](src/utils)：通用工具与 HTTP 封装

新增业务模块建议分层：

- `views/<domain>/<module>/index.vue`
- `views/<domain>/<module>/type.ts`
- `api/<domain>/<module>.ts`

## 命令与验证

- `vp install`：安装依赖
- `vp dev`：启动开发环境
- `vp build`：构建生产包
- `vp preview`：预览构建结果
- `vp type-check`：类型检查
- `vp lint`：执行 oxlint 和 eslint 自动修复
- `vp format`：执行 oxfmt 格式化

提交前至少执行：

- `vp type-check && vp lint`

## 环境配置

启动前优先检查以下文件：

- [.env](.env)
- [.env.development](.env.development)
- [.env.production](.env.production)

重点关注模块名、系统标题、接口地址等配置项。

## 注意事项

- Windows PowerShell 下如果 `vp` 被执行策略拦截，优先使用 `vp.cmd`

<!--VITE PLUS START-->

# Using Vite+, the Unified Toolchain for the Web

This project is using Vite+, a unified toolchain built on top of Vite, Rolldown, Vitest, tsdown, Oxlint, Oxfmt, and Vite Task. Vite+ wraps runtime management, package management, and frontend tooling in a single global CLI called `vp`. Vite+ is distinct from Vite, and it invokes Vite through `vp dev` and `vp build`. Run `vp help` to print a list of commands and `vp <command> --help` for information about a specific command.

Docs are local at `node_modules/vite-plus/docs` or online at https://viteplus.dev/guide/.

## Built-in Commands vs Scripts

`vp <name>` runs a built-in command. `vp run <name>` runs a `package.json` script or a `vite.config.ts` task. Scripts cannot overwrite built-ins, so `vp dev` and `vp run dev` may do different things. Check `package.json` and `vite.config.ts` first, and run `vp run <name>` when the project defines a script or task with that name.

## Running Scripts

Run TypeScript and JavaScript files with `vpx <file>`, for example `vpx ./scripts/seed.ts --dry-run`. It handles enums, decorators, JSX, and tsconfig `paths`, so do not add `tsx` or `ts-node` to run scripts. `vpx --watch <file>` reruns the file when a file it uses changes, in place of `tsx watch`. `vp node <file>` runs plain Node.js.

## Tool Versions

Run `vp toolchain` to show versions and relationships in the active Vite+ release. Add a tool name to select part of the graph. For example, run `vp toolchain vite`. Use `--global` to ignore the local `vite-plus` package. Use `vp why <package>` to show the package-manager dependency graph.

## Review Checklist

- [ ] Run `vp install` after pulling remote changes and before getting started.
- [ ] Run `vp check` and `vp test` to format, lint, type check and test changes.
- [ ] Check if there are `vite.config.ts` tasks or `package.json` scripts necessary for validation, run via `vp run <script>`.
- [ ] If setup, runtime, or package-manager behavior looks wrong, run `vp env doctor` and include its output when asking for help.

<!--VITE PLUS END-->
