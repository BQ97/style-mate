# 客户端微信小程序验收矩阵

本文用于跟踪客户端四项核心功能、必要的身份/图片/任务能力，以及对应的微信小程序验证。目标平台为微信小程序；自动化测试、生产构建和真实微信端验收分别记录，前两者不能代替真实服务端或设备验收。

## 验收状态

状态统一使用：`未运行`、`通过`、`失败`、`受阻`、`待人工验收`。只有附有可复查证据的项目才标记为通过。

| 范围 | 自动化覆盖位置 | 自动化结果 | 微信小程序实测 | 备注/证据 |
| --- | --- | --- | --- | --- |
| 登录、身份恢复、退出、账号切换及受保护页面拦截 | `src/pages/login/index.test.ts`、`src/router/customer-auth.test.ts`、`src/router/interceptor.test.ts`、`src/store/token.test.ts`、`src/store/user.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；仍需真实账号核对登录、401/403、重启恢复、切换账号及私有缓存清理。 |
| 衣物照片上传、压缩、识别任务恢复、候选复核及确认入橱 | `src/hooks/useCustomerImage.test.ts`、`src/api/recognition.test.ts`、`src/pages/wardrobe/recognition-state.test.ts`、`src/pages/wardrobe/mutations.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；真实微信上传及服务端识别仍待验证，识别候选需用户确认后入橱。 |
| 个人衣橱分页、筛选、详情、编辑和删除 | `src/api/wardrobe.test.ts`、`src/pages/wardrobe/wardrobe-state.test.ts`、`src/pages/wardrobe/pages.test.ts`、`src/pages/wardrobe/components/GarmentImage.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；使用真实账号核对分页、筛选、图片和越权状态。 |
| 偏好、授权候选、方案合法组合和跨页选择 | `src/api/styling.test.ts`、`src/pages/outfit/draft.test.ts`、`src/pages/outfit/plan.test.ts`、`src/pages/outfit/index.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；真实核对偏好、性别方案、选品来源及最终组合校验。 |
| AI 方案任务、结果、方案快照和保存 | `src/api/outfit.test.ts`、`src/pages/outfit/editor.test.ts`、`src/pages/outfit/editor-recovery.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；真实结果权限、任务恢复及失败状态仍需验收。 |
| 已保存方案、收藏和假人图生成/重试 | `src/api/saved-outfits.test.ts`、`src/pages/outfit/saved-state.test.ts`、`src/pages/outfit/saved-pages.test.ts`、`src/pages/outfit/components/MannequinImage.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；假人图与真人试穿的真实服务表现待验收。 |
| 本人主体复用/分析、虚拟试穿任务和个人历史 | `src/api/try-on.test.ts`、`src/pages/try-on/index.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；账号绑定、真实供应商效果及历史归属仍待验收。 |
| 首页、“我的”、资料和四功能导航 | `src/pages/index/home.test.ts`、`src/pages/index/index.test.ts`、`src/pages/me/me.test.ts`、`src/pages/me/profile.test.ts`、`src/tabbar/store.test.ts` | 通过（自动化） | 待人工验收 | 自动化测试通过；真实环境导航及资料流程待验收。 |

## 每轮自动化与构建记录

| 日期 | 命令 | 结果 | 证据/失败原因 |
| --- | --- | --- | --- |
| 2026-12-18 | `pnpm type-check` | 通过 | Corepack pnpm 10.10.0；退出码 0。 |
| 2026-12-18 | `pnpm lint` | 通过 | Corepack pnpm 10.10.0；退出码 0。 |
| 2026-12-18 | `pnpm test:run` | 通过 | Corepack pnpm 10.10.0；43 个测试文件、228 项测试全部通过。 |
| 2026-12-18 | `SKIP_OPEN_DEVTOOLS=true pnpm build:mp` | 通过 | Corepack pnpm 10.10.0，设置 `CHOKIDAR_USEPOLLING=true` 避免文件监听器 EMFILE；小程序生产构建完成。 |

## 微信开发者工具与真机记录

每次记录均填写目标环境和真实证据；没有真实服务/微信账号时保留“待人工验收”，不得用 mock、服务端单元测试或构建结果替代。

| 日期 | 设备/微信版本 | 小程序构建版本 | 账号与权限场景 | 流程/异常场景 | 结果 | 截图、日志或问题 Issue |
| --- | --- | --- | --- | --- | --- | --- |
| YYYY-MM-DD |  |  |  | 登录→有图入橱→方案→假人图→可选试穿 | 待人工验收 |  |
| YYYY-MM-DD |  |  |  | 无数据、网络失败、任务失败/恢复、权限撤销 | 待人工验收 |  |
| YYYY-MM-DD |  |  |  | 窄屏布局、弹层、导航与分享直达（若该入口属于当前产品流程） | 待人工验收 |  |

## 发布前配置与边界核对

- [ ] 确认真实 API 环境及顾客账号可用，按账号归属验证衣物、方案、主体和任务权限。
- [ ] 从服务部署方取得 `public` 图片磁盘的 HTTPS 地址；配置 `VITE_CUSTOMER_PUBLIC_IMAGE_BASE`，并在微信公众平台设置对应 downloadFile 合法域名。不能从 API 地址推测图片域名。
- [ ] 验证图片直链可由持有者无认证访问，并在客户端按产品要求说明；业务接口授权不能被描述为图片直链访问控制。
- [ ] 记录试穿/假人图供应商真实效果验证；未经验证的概念图不能作为真实效果验收。
- [ ] 对没有后端契约的搜索或任务历史能力标记为不适用/待依赖，不展示成已交付功能。

当前文件只提供可重复填写的验收模板，不表示任何尚未执行的自动化、真实接口、微信开发者工具或真机验收已经通过。
