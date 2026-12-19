# 员工端验收矩阵（Issue #70）

本矩阵区分当前 Vitest 自动化覆盖与仍需真实后端、微信开发者工具或真机确认的验收项。自动化测试使用 mock，不代表服务端或设备行为已验收。没有记录为“已通过”的手动项均待执行。

## 自动化覆盖映射

| 范围 | 当前自动化证据 | 覆盖边界 |
| --- | --- | --- |
| 身份、成员与路由 | `src/store/token.test.ts`、`src/router/access.test.ts`、`src/router/interceptor.test.ts`、`src/router/permission.test.ts`、`src/http/http.test.ts` | 覆盖登录恢复、访客浏览与受保护页面拦截、无/过期成员、普通员工管理页权限、403 清理门店等模拟响应；不验证真实账号角色、跨店服务端授权或并发设备会话。 |
| 衣橱与识别 | `src/api/wardrobe.test.ts`、`src/pages/wardrobe/add.test.ts`、`src/pages/wardrobe/index.test.ts`、`src/pages/wardrobe/detail.test.ts`、`src/http/private-image.test.ts` | 覆盖图片必填、识别任务响应校验、识别失败后手动录入、衣物编辑/删除确认、门店隔离和图片引用校验；不验证真实识别模型、真实文件存储或服务端删除快照。 |
| 搭配、任务恢复与快照 | `src/pages/outfit/outfit.test.ts`、`src/pages/outfit/session.test.ts`、`src/pages/outfit/result-images.test.ts`、`src/pages/outfit/detail-images.test.ts`、`src/pages/outfit/outfit-roles.test.ts`、`src/api/outfit-update.test.ts` | 覆盖衣物有效性、任务恢复作用域、保存与重复提交保护、失败重试状态、详情快照展示；不验证真实生成服务、图片供应商可用性或跨重启的设备存储差异。 |
| 虚拟试穿 | `src/pages/try-on/page.test.ts`、`src/pages/try-on/try-on.test.ts` | 覆盖当前照片上传、主体分析后创建任务、单任务提交、最多四件当前门店衣物、任务恢复/轮询/超时和结果校验；不验证真实试穿模型、供应商响应或最终图像质量。 |
| 错误与图片请求 | `src/http/http.test.ts`、`src/http/private-image.test.ts`，以及上述页面测试 | 覆盖部分模拟 403、上传/图片引用失败、请求失败与任务超时状态；Issue 中列出的完整状态码、网络环境和平台差异没有统一端到端覆盖。 |
| 首页、个人页和基础导航 | `src/pages/index/index.test.ts`、`src/pages/me/me.test.ts`、`src/pages/login/index.test.ts`、`src/pages/help/index.test.ts`、`src/tabbar/TabbarItem.test.ts`、`src/tabbar/store.test.ts` | 覆盖页面/组件单元行为，不等同于微信小程序 deep link、tab 切换或设备重启实测。 |

## 必须补做的真实环境验收

状态：**待真实后端与设备验证**。当前仓库配置了 `dev:mp`、`build:mp` 和 `@dcloudio/uni-automator` 依赖，但没有发现已配置的自动化设备用例或 E2E 测试脚本。依赖存在不代表模拟器测试已运行。

| 验收项 | 结果 | 记录要求 |
| --- | --- | --- |
| 真实员工身份与门店权限：访客、过期/停用、无门店、待审核、员工、店长；跨店和旧缓存直达 | 待执行 | 账号角色、门店、入口、预期/实际结果 |
| 真实衣物识别、识别失败后手动录入、删除后的搭配快照 | 待执行 | 后端环境、衣物/任务 ID、实际状态和快照表现 |
| 真实搭配生成、假人图生成/失败重试，以及保存后快照 | 待执行 | 任务 ID、图片供应商、生成状态和结果 |
| 真实试穿主体分析与任务：本人照片、搭配/衣物组合、发起人可见性 | 待执行 | 账号、任务 ID、请求类型、结果可见范围 |
| 微信开发者工具及真机：弱网/离线、登录过期、上传/模型/渲染错误、超时、重复操作、tab/deep link、重启和退出 | 待执行 | 设备/系统/微信版本、步骤、结果及截图或日志 |

## 项目自动化门禁

执行并记录以下命令的结果；它们只验证静态类型、lint 和单元测试，不替代上面的真实环境验收：

```sh
pnpm type-check && pnpm lint && pnpm test:run
```

只要真实后端、供应商或设备验收仍待执行，Issue #70 就保持打开；概念图或模拟响应不得记为真实生成通过。
