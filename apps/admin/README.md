# ohh-naive-admin

一个基于 Vue 3、TypeScript、Vite 和 Naive UI 的后台管理模板，适合作为中后台项目的起始骨架继续做业务开发。

## 快速开始

```sh
vp install
vp dev
```

新项目创建完成后，建议先做这几件事：

1. 修改 [.env](.env)、[.env.development](.env.development)、[.env.production](.env.production)
2. 调整模块名、系统标题、接口地址、上传地址等基础配置
3. 根据业务需要修改 [src/config/website.config.ts](src/config/website.config.ts)

## 内置内容

模板默认已经包含一套可继续扩展的后台基础能力：

- 登录页与基础布局
- 仪表盘、异常页、重定向页、iframe 页
- 表格、表单、抽屉、上传、富文本、媒体预览等常用业务组件
- Pinia 状态管理、Vue Router 模块化路由、Axios 请求封装
- ECharts、xlsx、文件上传、PDF 预览等常见后台功能支撑

当前示例页面主要位于 [src/views](src/views)，包括：

- [src/views/dashboard](src/views/dashboard)
- [src/views/exception](src/views/exception)
- [src/views/iframe](src/views/iframe)
- [src/views/system](src/views/system)

## 技术栈

- Vue 3 + TypeScript + Vite
- Naive UI
- Pinia
- Vue Router
- Tailwind CSS + Less
- eslint + oxlint + oxfmt

## 环境要求

- Node.js: 24.11.1
- pnpm: 10.33.0

## 常用命令

```sh
vp install
vp dev
vp run dev:mock
vp build
vp preview
vp test run
vp type-check
vp lint
vp format
```

## Mock 开发环境

Mock 通过 Vite 开发服务器中间件实现，只在 `mock` 模式下启用，不会进入生产构建。

```sh
vp run dev:mock
```

默认账号：

- `admin / 123456`：拥有完整示例权限。
- `operator / 123456`：拥有受限示例权限。

当前 Mock 按 [API.md](API.md) 对齐管理员单 access token 登录、管理员资料读取、退出和图片上传；Mock 账号仅用于界面开发，不能作为真实接口联调结果。Mock 不实现刷新 token、登录检查或修改密码等未列出的后台接口。请求处理位于 [mock/handlers.ts](mock/handlers.ts)。

门店管理对接真实管理员 API，支持按名称查询、新增、修改和启停门店。查看员工会跳转至员工列表并按门店筛选有效成员；当前员工页面仅提供查询。门店禁用后，服务端会阻止该门店的业务访问，包括店长和员工的付费任务；重新启用后仍需有效订阅才能创建付费任务。Mock 暂不提供门店和员工接口。

自动化测试：

```sh
vp test run
```

## 环境配置

默认环境变量定义在以下文件中：

- [.env](.env)
- [.env.development](.env.development)
- [.env.production](.env.production)

常用配置项包括：

- `VITE_PORT`：本地开发端口
- `VITE_GLOB_MODULE_NAME`：模块名，也是接口前缀和存储前缀的一部分
- `VITE_GLOB_APP_TITLE`：页面标题
- `VITE_GLOB_API_URL`：接口根地址
- `VITE_GLOB_API_URL_PREFIX`：接口业务前缀
- `VITE_GLOB_UPLOAD_URL`：上传接口地址
- `VITE_GLOB_PROJECT_VERSION`：前端展示版本号

管理员 API 请求使用 `/api/admin` 前缀；图片上传地址为 `/api/admin/system/upload`。图片上传仅支持 JPG、PNG、WebP，最大 10240 KB，认证使用现有 access token 的 Bearer 头。

界面品牌相关配置可在 [src/config/website.config.ts](src/config/website.config.ts) 中继续调整。

## 目录结构

- [src/api](src/api)：接口调用层，仅放请求封装
- [src/views](src/views)：页面编排与交互逻辑
- [src/components](src/components)：可复用业务组件
- [src/store](src/store)：全局状态与跨页面状态
- [src/router/modules](src/router/modules)：按业务模块拆分的路由定义
- [src/utils](src/utils)：通用工具与 HTTP 封装
- [build](build)：Vite 构建辅助脚本和插件
- [public](public)：静态资源
- [types](types)：全局类型与声明文件

新增业务模块建议分层：

- `views/<domain>/<module>/index.vue`
- `views/<domain>/<module>/type.ts`
- `api/<domain>/<module>.ts`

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

项目同时使用两套自动导入机制：

- Components（unplugin-vue-components）：负责模板组件标签自动注册
- AutoImport（unplugin-auto-import）：负责脚本符号自动导入

关键规则：

- 以 [build/vite/plugin/index.ts](build/vite/plugin/index.ts) 为唯一配置来源
- [components.d.ts](components.d.ts) 与 [auto-imports.d.ts](auto-imports.d.ts) 为生成文件，禁止手改
- render、h、JSX 中使用的符号属于脚本作用域，只能依赖 AutoImport 或显式 import
- `Table.vue` 会注册为 `Table`，`BasicTable` 是否可省略 import 以 [auto-imports.d.ts](auto-imports.d.ts) 声明为准
- 修改自动导入配置后必须重启 `vp dev`

## 提交前检查

- 必跑：`vp type-check && vp lint`
- 确认无 TypeScript 错误
- 确认页面结构和交互符合列表页标准

## 参考文档

- Vite+ 配置参考：https://viteplus.dev/config/
