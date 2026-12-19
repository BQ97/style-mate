# 员工端 API

员工接口，按当前门店权限提供成员管理、衣橱、识别、商品、搭配、服务领取、试穿和订阅能力。

> 文档来源：`apps/style-mate-api/app/Modules/Employee/Http/Controllers` 的属性路由、Request 校验规则和控制器返回类型。

## 通用约定

- API 前缀：`/api`。除健康检查和登录外，接口按路由中声明的 `auth:sanctum` 和角色中间件鉴权。
- 业务响应统一为 `{"ret": 200, "data": ..., "msg": "ok"}`；受控业务错误通常仍使用 HTTP 200，通过 `ret` 表示业务码。
- 分页参数通常为 `per_page`（必填，1–100）和 `current_page`（可选，默认 1）；部分列表接口还有模块专属筛选参数。
- 路径参数会由 `RouteParametersRequest` 校验为正整数；领取令牌为字符串。

## 模块索引

- [衣物识别](#recognitioncontroller)：2 个接口
- [认证](#commoncontroller)：2 个接口
- [系统健康](#healthcontroller)：1 个接口
- [门店成员](#membershipcontroller)：12 个接口
- [搭配方案](#outfitcontroller)：9 个接口
- [门店商品](#productcontroller)：1 个接口
- [顾客服务](#servicecontroller)：4 个接口
- [门店工作台](#storecontroller)：1 个接口
- [订阅与支付](#subscriptioncontroller)：7 个接口
- [系统与文件](#systemcontroller)：4 个接口
- [虚拟试穿](#tryoncontroller)：4 个接口
- [衣橱管理](#wardrobecontroller)：5 个接口

## 接口详情

<a id="recognitioncontroller"></a>
### 衣物识别

控制器：`app/Modules/Employee/Http/Controllers/RecognitionController.php`

#### `GET /api/employee/ai-tasks/{taskId}`

- **路由名**：`employee.recognition.show`
- **用途**：查询衣物识别任务及候选标签。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/RecognitionController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- `result` 中的分类与标签同时返回稳定 ID、`code` 和展示名称（如 `category_id`、`category`、`category_label`）；无法匹配发布规则时对应 ID 为 `null`，并返回 `needs_review=true`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/wardrobe/recognition-tasks`

- **路由名**：`employee.recognition.store`
- **用途**：创建门店衣物识别任务，结果由员工确认后录入衣橱。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/RecognitionController.php` 的 `store()`

**请求参数**
- Request 校验：`RecognitionTaskRequest`
- 字段：
  - `image_ref`：`'required' 'string' 'max:2048'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="commoncontroller"></a>
### 认证

控制器：`app/Modules/Employee/Http/Controllers/CommonController.php`

#### `POST /api/employee/auth/logout`

- **路由名**：`employee.common.logout`
- **用途**：退出登录，撤销当前 Sanctum Token。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/CommonController.php` 的 `logout()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{revoked: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/auth/wechat/phone-login`

- **路由名**：`employee.common.login`
- **用途**：登录，使用微信手机号一键登录并签发 Sanctum Token。
- **鉴权**：`api`
- **实现**：`app/Modules/Employee/Http/Controllers/CommonController.php` 的 `login()`

**请求参数**
- Request 校验：`WechatPhoneLoginRequest`
- 字段：
  - `login_code`：`'required' 'string' 'max:255'`
  - `phone_code`：`'required' 'string' 'max:255'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', mobile_update_required: bool, employee: array{id: int, name: string|null, role: string}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="healthcontroller"></a>
### 系统健康

控制器：`app/Modules/Employee/Http/Controllers/HealthController.php`

#### `GET /api/employee/health`

- **路由名**：`employee.health`
- **用途**：确认员工端路由和服务可用。
- **鉴权**：`api`
- **实现**：`app/Modules/Employee/Http/Controllers/HealthController.php` 的 `show()`

**请求参数**
- 无请求参数。

**响应结果**
- 控制器声明：`array{module: string}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="membershipcontroller"></a>
### 门店成员

控制器：`app/Modules/Employee/Http/Controllers/MembershipController.php`

#### `POST /api/employee/invitations/accept`

- **路由名**：`employee.membership.accept-invitation`
- **用途**：使用店长邀请加入门店。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `acceptInvitation()`

**请求参数**
- Request 校验：`AcceptInvitationRequest`
- 字段：
  - `token`：`'required' 'string' 'min:32' 'max:128'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, store_id: int, status: 'active'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/employee/membership`

- **路由名**：`employee.membership.leave`
- **用途**：员工主动离开当前门店并撤销门店访问权限。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `leave()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'removed'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/membership`

- **路由名**：`employee.membership.current`
- **用途**：查询当前员工的门店成员关系或加入申请状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `current()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{membership: array<string, mixed>|null, application: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/membership/applications`

- **路由名**：`employee.membership.apply`
- **用途**：申请加入指定门店，申请时只提交姓名。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `apply()`

**请求参数**
- Request 校验：`ApplyMembershipRequest`
- 字段：
  - `store_id`：`'required' 'integer' 'exists:stores id'`
  - `name`：`'required' 'string' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'pending'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/store/invitations`

- **路由名**：`employee.membership.create-invitation`
- **用途**：店长创建有期限的门店邀请。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `createInvitation()`

**请求参数**
- Request 校验：`CreateInvitationRequest`
- 字段：
  - `expires_at`：`'required' 'date' 'after:now'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{invitation_id: int, token: string, expires_at: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/store/join-requests`

- **路由名**：`employee.membership.join-requests`
- **用途**：店长查询当前门店待审批的加入申请。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `joinRequests()`

**请求参数**
- Request 校验：`JoinRequestIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `status`：`'sometimes' 'in:pending rejected'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/store/join-requests/{membershipId}/approve`

- **路由名**：`employee.membership.approve`
- **用途**：店长批准员工加入申请。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `approveJoinRequest()`

**请求参数**
- 路径参数：
  - `membershipId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'active'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/store/join-requests/{membershipId}/reject`

- **路由名**：`employee.membership.reject`
- **用途**：店长拒绝员工加入申请。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `rejectJoinRequest()`

**请求参数**
- 路径参数：
  - `membershipId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{membership_id: int, status: 'rejected'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/store/manager-transfer/{employeeId}`

- **路由名**：`employee.membership.manager-transfer`
- **用途**：转移当前门店店长身份。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `transferManager()`

**请求参数**
- 路径参数：
  - `employeeId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/store/members`

- **路由名**：`employee.membership.members`
- **用途**：店长查询当前门店员工列表。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `members()`

**请求参数**
- Request 校验：`MemberIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `status`：`'sometimes' 'in:active removed'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/employee/store/members/{employeeId}`

- **路由名**：`employee.membership.remove-member`
- **用途**：店长移除当前门店员工。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `removeMember()`

**请求参数**
- 路径参数：
  - `employeeId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee_id: int, status: 'removed'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/stores`

- **路由名**：`employee.store.create`
- **用途**：创建门店并建立当前员工的店长成员关系。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/MembershipController.php` 的 `createStore()`

**请求参数**
- Request 校验：`CreateStoreRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="outfitcontroller"></a>
### 搭配方案

控制器：`app/Modules/Employee/Http/Controllers/OutfitController.php`

#### `POST /api/employee/outfit-generations`

- **路由名**：`employee.outfit.generate`
- **用途**：创建搭配方案生成任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `generate()`

**请求参数**
- Request 校验：`OutfitGenerationRequest`
- 字段：
  - `source`：`'required' 'in:store_wardrobe store_products mixed'`
  - `plan_gender`：`'required' 'in:male female'`
  - `occasion_id`：必填，须为启用中的场合选项 ID。
  - `style`：`'nullable' 'string' 'max:100'`
  - `budget_max`：`'nullable' 'numeric' 'min:0'`
  - `season_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用季节 ID。
  - `preferred_color_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用颜色 ID。
  - `excluded_color_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用颜色 ID。
  - `garment_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复且存在的衣物 ID。

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/outfit-generations/{taskId}`

- **路由名**：`employee.outfit.generation`
- **用途**：查询搭配生成任务状态和结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `showGeneration()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/outfit-renders/{taskId}`

- **路由名**：`employee.outfit.render-status`
- **用途**：查询本人发起的假人穿搭展示图任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `showRender()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/outfits`

- **路由名**：`employee.outfit.index`
- **用途**：查询当前员工本人创建的搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `index()`

**请求参数**
- Request 校验：`OutfitIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `status`：`'sometimes' 'in:draft saved'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/outfits`

- **路由名**：`employee.outfit.store`
- **用途**：创建当前员工的搭配草稿。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `store()`

**请求参数**
- Request 校验：`OutfitStoreRequest`
- 字段：
  - `title`：`'nullable' 'string' 'max:200'`
  - `conditions`：`'sometimes' 'array'`
  - `description`：`'nullable' 'string' 'max:5000'`
  - `plan_gender`：`'required' 'in:male female'`
  - `items`：`'required' 'array' 'min:1' 'max:12'`
  - `items.*.garment_id`：`'nullable' 'integer' 'min:1' 'exists:garments id'`
  - `items.*.position`：`'required' 'integer' 'min:0'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/outfits/{outfitId}`

- **路由名**：`employee.outfit.show`
- **用途**：查询本人搭配方案详情。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>, items: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/employee/outfits/{outfitId}`

- **路由名**：`employee.outfit.update`
- **用途**：修改本人尚未保存的搭配草稿。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`OutfitUpdateRequest`
- 字段：
  - `title`：`'sometimes' 'nullable' 'string' 'max:200'`
  - `conditions`：`'sometimes' 'array'`
  - `description`：`'sometimes' 'nullable' 'string' 'max:5000'`
  - `plan_gender`：`'sometimes' 'required' 'in:male female'`
  - `items`：`'sometimes' 'array' 'min:1' 'max:12'`
  - `items.*.garment_id`：`'nullable' 'integer' 'min:1' 'exists:garments id'`
  - `items.*.position`：`'required_with:items' 'integer' 'min:0'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/outfits/{outfitId}/mannequin-renders`

- **路由名**：`employee.outfit.render`
- **用途**：基于本人已选方案创建假人穿搭展示图任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `render()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/outfits/{outfitId}/save`

- **路由名**：`employee.outfit.save`
- **用途**：保存本人搭配方案，首次保存时创建并关联服务记录。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/OutfitController.php` 的 `save()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`SaveOutfitRequest`
- 字段：
  - `customer_name`：`'nullable' 'string' 'max:100'`
  - `customer_phone`：`'nullable' 'string' 'max:32'`
  - `needs`：`'nullable' 'string' 'max:5000'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, status: 'saved'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="productcontroller"></a>
### 门店商品

控制器：`app/Modules/Employee/Http/Controllers/ProductController.php`

#### `GET /api/employee/products`

- **路由名**：`employee.products.index`
- **用途**：查询当前门店可访问的商品。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/ProductController.php` 的 `index()`

**请求参数**
- Request 校验：`ProductIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `category_id`：`'sometimes' 'integer' 'min:1'`
  - `color_id`：`'sometimes' 'integer' 'min:1'`
  - `min_price`：`'sometimes' 'numeric' 'min:0'`
  - `max_price`：`'sometimes' 'numeric' 'min:0' 'gte:min_price'`
  - `sale_status`：`'sometimes' 'in:available unavailable unknown'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="servicecontroller"></a>
### 顾客服务

控制器：`app/Modules/Employee/Http/Controllers/ServiceController.php`

#### `GET /api/employee/services`

- **路由名**：`employee.service.index`
- **用途**：查询当前员工本人创建的服务记录。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/ServiceController.php` 的 `index()`

**请求参数**
- Request 校验：`ServiceIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `created_from`：`'sometimes' 'date'`
  - `created_to`：`'sometimes' 'date' 'after_or_equal:created_from'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/services/{serviceId}`

- **路由名**：`employee.service.show`
- **用途**：查询当前员工本人创建的服务记录及关联方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/ServiceController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `serviceId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{service: array<string, mixed>, claim_links: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/services/{serviceId}/claim-links`

- **路由名**：`employee.service.create-claim-link`
- **用途**：为本人未领取的服务记录创建顾客领取入口。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/ServiceController.php` 的 `createClaimLink()`

**请求参数**
- 路径参数：
  - `serviceId`：integer，必填。
- Request 校验：`CreateClaimLinkRequest`
- 字段：
  - `expires_at`：`'required' 'date' 'after:now' 'before_or_equal:'.now()->addDays(7)->toDateTimeString()`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{link_id: int, token: string, expires_at: string, url: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/employee/services/{serviceId}/claim-links/{linkId}`

- **路由名**：`employee.service.revoke-claim-link`
- **用途**：撤销本人服务记录尚未领取的领取入口。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/ServiceController.php` 的 `revokeClaimLink()`

**请求参数**
- 路径参数：
  - `serviceId`：integer，必填。
  - `linkId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{link_id: int, revoked: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="storecontroller"></a>
### 门店工作台

控制器：`app/Modules/Employee/Http/Controllers/StoreController.php`

#### `GET /api/employee/store/workspace`

- **路由名**：`employee.store.workspace`
- **用途**：查询当前员工工作台及当前门店摘要。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/StoreController.php` 的 `workspace()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{store: array<string, mixed>|null, membership: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="subscriptioncontroller"></a>
### 订阅与支付

控制器：`app/Modules/Employee/Http/Controllers/SubscriptionController.php`

#### `GET /api/employee/subscription`

- **路由名**：`employee.subscription.show`
- **用途**：查询当前门店员工订阅状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `show()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- `data`：`{status: 'none'|'pending_payment'|'active'|'expired', active: boolean, plan: object|null, started_at: string|null, expires_at: string|null, pending_order: {id: number, status: 'pending'|'failed'}|null}`。`plan` 为服务端套餐快照，包含 `plan_id`、`code`、`name`、`duration_label`、`duration_days`、`benefits`、`display_price`、`currency`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/subscription/demo-activate`

- **路由名**：`employee.subscription.demo-activate`
- **用途**：已停用的兼容路由；固定返回 `410`，前端不得调用。购买和续订必须使用订单及模拟支付接口。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `demoActivate()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{active: bool, plan: string, expires_at: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/subscription/orders`

- **路由名**：`employee.subscription.orders`
- **用途**：查询当前门店员工订阅状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `orders()`

**请求参数**
- Request 校验：`PaginatedRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`

**响应结果**
- `data`：Laravel 分页对象 `{current_page, last_page, data: SubscriptionOrder[]}`。订单项包含 `id`、`status`、`amount`、`currency`、`plan` 套餐快照、`paid_at`、`created_at`、`is_simulated: true`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/subscription/orders`

- **路由名**：`employee.subscription.order-create`
- **用途**：查询当前门店员工订阅状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `createOrder()`

**请求参数**
- Request 校验：`SubscriptionOrderRequest`
- 字段：`plan_id` 为已发布套餐 ID；`idempotency_key` 为 UUID。

**响应结果**
- `data`：`SubscriptionOrder`；创建订单只返回服务端的 `pending` 状态，不代表订阅已激活。相同幂等键重试返回同一订单。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/subscription/orders/{orderId}`

- **路由名**：`employee.subscription.order`
- **用途**：查询当前门店员工订阅状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `showOrder()`

**请求参数**
- 路径参数：
  - `orderId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- `data`：指定门店的 `SubscriptionOrder`；仅当前门店订单可读。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/subscription/orders/{orderId}/simulate-payment`

- **路由名**：`employee.subscription.order-pay`
- **用途**：查询当前门店员工订阅状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `payOrder()`

**请求参数**
- 路径参数：
  - `orderId`：integer，必填。
- Request 校验：`SubscriptionPaymentRequest`
- 字段：`simulate_success` 为 boolean；模拟成功用 `true`，模拟失败用 `false`。

**响应结果**
- `data`：更新后的 `SubscriptionOrder`。只有 `status='paid'` 才激活/续订门店权益；失败为 `status='failed'`，可重试。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/subscription/plans`

- **路由名**：`employee.subscription.plans`
- **用途**：查询当前门店员工订阅状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SubscriptionController.php` 的 `plans()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- `data`：已发布套餐数组，字段包括 `id`、`code`、`name`、`description`、`duration_label`、`duration_days`、`benefits`、`display_price`、`currency`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="systemcontroller"></a>
### 系统与文件

控制器：`app/Modules/Employee/Http/Controllers/SystemController.php`

#### `GET /api/employee/system/taxonomy`

- **路由名**：`employee.system.taxonomy`
- **用途**：读取当前发布的衣物分类与标签选项，供门店衣橱录入与筛选使用。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SystemController.php` 的 `taxonomy()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string|array<string, mixed>}`
- 成功时 `data.taxonomy` 为当前发布版本，包含 `version`、`categories`（含 `subcategories`）、`colors`、`patterns`、`seasons`、`occasions` 和 `tags`。
- 尚未发布分类规则时返回 `ret=503`，`msg="衣物分类规则尚未发布，请稍后重试。"`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/system/profile`

- **路由名**：`employee.system.profile`
- **用途**：查询当前员工个人信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SystemController.php` 的 `showProfile()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee: array{id: int, name: string|null, nickname: string|null, mobile: string|null}, store: array{id: int, name: string}|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/employee/system/profile`

- **路由名**：`employee.system.update-profile`
- **用途**：设置当前员工个人信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SystemController.php` 的 `updateProfile()`

**请求参数**
- Request 校验：`UpdateProfileRequest`
- 字段：
  - `name`：`'sometimes' 'nullable' 'string' 'max:100'`
  - `nickname`：`'sometimes' 'nullable' 'string' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee: array{id: int, name: string|null, nickname: string|null}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/system/upload`

- **路由名**：`employee.system.upload-file`
- **用途**：上传员工允许使用的文件。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/SystemController.php` 的 `uploadFile()`

**请求参数**
- Request 校验：`UploadFileRequest`
- 字段：
  - `file`：`'required' 'file' 'image' 'mimes:jpg jpeg png webp' 'extensions:jpg jpeg png webp' 'max:10240'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{mimeType: string|null, size: int, lastModified: int, visibility: string, url: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="tryoncontroller"></a>
### 虚拟试穿

控制器：`app/Modules/Employee/Http/Controllers/TryOnController.php`

#### `GET /api/employee/try-on/tasks`

- **路由名**：`employee.try-on.index`
- **用途**：查询当前员工创建的试穿任务历史。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/TryOnController.php` 的 `index()`

**请求参数**
- Request 校验：`TryOnTaskIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `outfit_id`：`'sometimes' 'integer' 'min:1'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/try-on/tasks`

- **路由名**：`employee.try-on.store`
- **用途**：创建当前员工的虚拟试穿任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/TryOnController.php` 的 `store()`

**请求参数**
- Request 校验：`TryOnTaskRequest`
- 字段：
  - `outfit_id`：`'required_without:garment_ids' 'prohibits:garment_ids' 'integer' 'min:1' 'exists:outfits id'`
  - `garment_ids`：`'required_without:outfit_id' 'prohibits:outfit_id' 'array' 'min:1' 'max:4'`
  - `garment_ids.*`：`'required' 'integer' 'min:1' 'distinct' 'exists:garments id'`
  - `subject_id`：`'required' 'integer' 'min:1'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, is_simulated: false}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/employee/try-on/tasks/{taskId}`

- **路由名**：`employee.try-on.destroy`
- **用途**：删除当前员工自己的试穿任务或结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/TryOnController.php` 的 `destroy()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, deleted: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/try-on/tasks/{taskId}`

- **路由名**：`employee.try-on.show`
- **用途**：查询当前员工试穿任务及结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/TryOnController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="wardrobecontroller"></a>
### 衣橱管理

控制器：`app/Modules/Employee/Http/Controllers/WardrobeController.php`

#### `GET /api/employee/wardrobe/items`

- **路由名**：`employee.wardrobe.index`
- **用途**：查询当前门店共享衣橱。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/WardrobeController.php` 的 `index()`

**请求参数**
- Request 校验：`GarmentIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `category_id`：`'sometimes' 'integer' 'min:1'`
  - `color_id`：`'sometimes' 'integer' 'min:1'`
  - `season_id`：`'sometimes' 'integer' 'min:1'`
  - `occasion_id`：`'sometimes' 'integer' 'min:1'`
  - `source`：`'sometimes' 'in:manual recognition store_product'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/employee/wardrobe/items`

- **路由名**：`employee.wardrobe.store`
- **用途**：新增当前门店衣物或保存已确认的识别结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/WardrobeController.php` 的 `store()`

**请求参数**
- Request 校验：`StoreGarmentRequest`
- `image_ref` 必填且必须存在于私有图片存储中。
- `recognition_task_id` 可空；提供时任务必须成功且与图片、员工门店归属匹配，同一任务不可重复关联。
- `source=recognition` 不再要求必须提供识别任务；`store_product` 保留门店商品候选语义，旧来源值保持兼容。
- 字段：
  - `image_ref`：`'required' 'string' 'max:2048'`
  - `recognition_task_id`：`'nullable' 'integer' 'min:1' 'exists:ai_tasks id'`
  - `category_id`：`'required'`，须为启用中的一级分类 ID。
  - `subcategory_id`：`'nullable'`，须为启用中的二级分类 ID 且属于所选 `category_id`。
  - `color_id`、`secondary_color_id`：`'nullable'`，须为启用中的颜色 ID。
  - `pattern_id`：`'nullable'`，须为启用中的图案 ID。
  - `gender`：`'nullable' 'string' 'in:male female unisex'`
  - `top_role`：`'nullable' 'string' 'in:base inner outer both'`
  - `season_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用季节 ID。
  - `occasion_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用场合 ID。
  - `source`：`'required' 'in:manual recognition store_product'`
  - `size`：`'nullable' 'string' 'max:50'`
  - `brand`：`'nullable' 'string' 'max:100'`
  - `price`：`'nullable' 'numeric' 'min:0'`
  - `sale_status`：`'nullable' 'in:available unavailable unknown'`
  - `notes`：`'nullable' 'string' 'max:5000'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}`
- `garment` 返回 `category_id`/`category`/`category_label` 等 ID、code、label 三元组，列表型标签返回 `season_ids`/`seasons`/`season_labels` 与 `occasion_ids`/`occasions`/`occasion_labels`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/employee/wardrobe/items/{garmentId}`

- **路由名**：`employee.wardrobe.destroy`
- **用途**：删除当前门店衣物。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/WardrobeController.php` 的 `destroy()`

**请求参数**
- 路径参数：
  - `garmentId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment_id: int, deleted: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/employee/wardrobe/items/{garmentId}`

- **路由名**：`employee.wardrobe.show`
- **用途**：查询当前门店衣物详情。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/WardrobeController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `garmentId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/employee/wardrobe/items/{garmentId}`

- **路由名**：`employee.wardrobe.update`
- **用途**：修改当前门店衣物。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureEmployee`
- **实现**：`app/Modules/Employee/Http/Controllers/WardrobeController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `garmentId`：integer，必填。
- Request 校验：`UpdateStoreGarmentRequest`
- 字段：
  - `image_ref`：`'sometimes' 'string' 'max:2048'`
  - `category_id`：`'sometimes' 'required'`，须为启用中的一级分类 ID。
  - `subcategory_id`：`'sometimes' 'nullable'`，须为启用中的二级分类 ID 且属于所选 `category_id`。
  - `color_id`、`secondary_color_id`：`'sometimes' 'nullable'`，须为启用中的颜色 ID。
  - `pattern_id`：`'sometimes' 'nullable'`，须为启用中的图案 ID。
  - `gender`：`'sometimes' 'nullable' 'string' 'in:male female unisex'`
  - `top_role`：`'sometimes' 'nullable' 'string' 'in:base inner outer both'`
  - `season_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用季节 ID。
  - `occasion_ids`：`'sometimes' 'array' 'max:20'`，元素须为互不重复的启用场合 ID。
  - `size`：`'sometimes' 'nullable' 'string' 'max:50'`
  - `brand`：`'sometimes' 'nullable' 'string' 'max:100'`
  - `price`：`'sometimes' 'nullable' 'numeric' 'min:0'`
  - `sale_status`：`'sometimes' 'nullable' 'in:available unavailable unknown'`
  - `notes`：`'sometimes' 'nullable' 'string' 'max:5000'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

## 维护说明

- 路由、参数或控制器返回结构变更时，应同步更新本文件。
- 本文件只记录当前已注册接口；未注册的计划接口不列入索引。
