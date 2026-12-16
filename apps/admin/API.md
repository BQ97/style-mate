# 后台管理端 API

后台管理员接口，覆盖认证、平台概览、门店/员工/客户治理、衣物分类、订阅套餐、AI 任务诊断和服务领取查询。

> 文档来源：`apps/style-mate-api/app/Modules/Admin/Http/Controllers` 的属性路由、Request 校验规则和控制器返回类型。

## 通用约定

- API 前缀：`/api`。除健康检查、登录、客户领取链接预览外，接口按路由中声明的 `auth:sanctum` 和角色中间件鉴权。
- 业务响应统一为 `{"ret": 200, "data": ..., "msg": "ok"}`；受控业务错误通常仍使用 HTTP 200，通过 `ret` 表示业务码。
- 分页参数通常为 `per_page`（必填，1–100）和 `current_page`（可选，默认 1）；部分列表接口还有模块专属筛选参数。
- 路径参数会由 `RouteParametersRequest` 校验为正整数；领取令牌为字符串。

## 模块索引

- [AI 配置](#aiconfigcontroller)：1 个接口
- [AI 任务](#aitaskcontroller)：2 个接口
- [认证](#authcontroller)：3 个接口
- [客户管理](#customercontroller)：4 个接口
- [仪表盘](#dashboardcontroller)：1 个接口
- [员工管理](#employeecontroller)：6 个接口
- [衣物分类](#garmenttaxonomycontroller)：16 个接口
- [系统健康](#healthcontroller)：1 个接口
- [服务领取](#serviceclaimcontroller)：2 个接口
- [门店管理](#storecontroller)：5 个接口
- [订阅套餐](#subscriptionplancontroller)：4 个接口
- [系统与文件](#systemcontroller)：3 个接口

## 接口详情

<a id="aiconfigcontroller"></a>
### AI 配置

控制器：`app/Modules/Admin/Http/Controllers/AiConfigController.php`

#### `GET /api/admin/ai-config`

- **路由名**：`admin.ai-config.show`
- **用途**：读取 AI 服务商、模型、队列能力和配额状态。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/AiConfigController.php` 的 `show()`

**请求参数**
- 无请求参数。

**响应结果**
- 控制器声明：`array{operations: array<string, mixed>, quota: array{enforced: bool, limits: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="aitaskcontroller"></a>
### AI 任务

控制器：`app/Modules/Admin/Http/Controllers/AiTaskController.php`

#### `GET /api/admin/ai-tasks`

- **路由名**：`admin.ai-task.index`
- **用途**：分页查询 AI 任务，并支持按门店、状态和类型筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/AiTaskController.php` 的 `index()`

**请求参数**
- Request 校验：`AiTaskIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `store_id`：`'sometimes' 'integer' 'min:1'`
  - `status`：`'sometimes' 'in:pending processing succeeded failed'`
  - `task_type`：`'sometimes' 'in:recognition try_on outfit'`
  - `operation`：`'sometimes' 'in:recognition plan mannequin_render try_on'`
  - `created_by_employee_id`：`'sometimes' 'integer' 'min:1'`
  - `created_by_customer_id`：`'sometimes' 'integer' 'min:1'`
  - `created_from`：`'sometimes' 'date_format:Y-m-d'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/ai-tasks/{taskId}`

- **路由名**：`admin.ai-task.show`
- **用途**：查询 AI 任务详情及诊断信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/AiTaskController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="authcontroller"></a>
### 认证

控制器：`app/Modules/Admin/Http/Controllers/AuthController.php`

#### `POST /api/admin/auth/login`

- **路由名**：`admin.auth.login`
- **用途**：管理员登录并签发 Sanctum 访问令牌。
- **鉴权**：`api`
- **实现**：`app/Modules/Admin/Http/Controllers/AuthController.php` 的 `login()`

**请求参数**
- Request 校验：`AdminLoginRequest`
- 字段：
  - `username`：`'required' 'string'`，管理员手机号或邮箱。
  - `password`：`'required' 'string'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', manager: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/auth/logout`

- **路由名**：`admin.auth.logout`
- **用途**：撤销当前管理员的访问令牌。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/AuthController.php` 的 `logout()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{revoked: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/auth/profile`

- **路由名**：`admin.auth.profile`
- **用途**：返回当前已认证的管理员资料。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/AuthController.php` 的 `profile()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{manager: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="managercontroller"></a>
### 管理员账号管理

控制器：`app/Modules/Admin/Http/Controllers/ManagerController.php`

#### `GET /api/admin/managers`

- **路由名**：`admin.manager.index`
- **用途**：分页查询管理员账号，并支持关键词、账号状态和角色筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`

**请求参数**
- Request 校验：`ManagerIndexRequest`
- `keyword`：可选，姓名、昵称、邮箱或手机号关键词。
- `status`：可选，`active` 或 `disabled`。
- `role`：可选，角色关键词。
- `current_page`、`per_page`：分页参数。

**响应结果**
- 列表项只包含 `id`、`name`、`nickname`、`mobile`、`email`、`role`、`status`、`last_login_at`、`created_at`，不返回密码或令牌。

#### `GET /api/admin/managers/{managerId}`

- **路由名**：`admin.manager.show`
- **用途**：查询管理员账号详情。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`

#### `POST /api/admin/managers`

- **路由名**：`admin.manager.store`
- **用途**：创建管理员账号。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`

**请求参数**
- Request 校验：`CreateManagerRequest`
- `name`：可选，姓名。
- `nickname`：可选，昵称。
- `email`：必填，邮箱，必须唯一。
- `mobile`：必填，手机号，必须唯一。
- `password`：必填，至少 8 个字符。
- `role`：可选，`super_admin` 或 `admin`，默认 `super_admin`。
- 禁止提交 `status`、`remember_token`。

#### `PATCH /api/admin/managers/{managerId}`

- **路由名**：`admin.manager.update`
- **用途**：更新管理员资料、角色或密码；密码变更会撤销该管理员已有访问令牌。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`

**请求参数**
- Request 校验：`UpdateManagerRequest`
- 支持 `name`、`nickname`、`email`、`mobile`、`password`、`role`。
- 禁止提交 `status`、`remember_token`；账号启停使用独立状态接口。

#### `PATCH /api/admin/managers/{managerId}/status`

- **路由名**：`admin.manager.update-status`
- **用途**：启用或禁用管理员账号；禁用后立即撤销该账号的全部 API 访问令牌。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`

**请求参数**
- Request 校验：`UpdateManagerStatusRequest`
- `status`：必填，`active` 或 `disabled`。
- 不允许禁用当前登录管理员或最后一个启用的超级管理员。

#### `DELETE /api/admin/managers/{managerId}`

- **路由名**：`admin.manager.destroy`
- **用途**：删除管理员账号并撤销其全部访问令牌。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- 不允许删除当前登录管理员或最后一个启用的超级管理员。

<a id="customercontroller"></a>
### 客户管理

控制器：`app/Modules/Admin/Http/Controllers/CustomerController.php`

#### `GET /api/admin/customers`

- **路由名**：`admin.customer.index`
- **用途**：分页查询顾客，并支持关键词和状态筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/CustomerController.php` 的 `index()`

**请求参数**
- Request 校验：`CustomerIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 列表项包含客户 `id`、姓名、昵称、手机号、`last_login_at`、状态和创建时间；不返回微信身份凭据。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/customers/{customerId}`

- **路由名**：`admin.customer.show`
- **用途**：查询顾客资料及其服务领取记录摘要。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/CustomerController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `customerId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{customer: array<string, mixed>, claim_summary: array<string, int>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/customers/{customerId}`

- **路由名**：`admin.customer.update`
- **用途**：查询顾客资料及其服务领取记录摘要。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/CustomerController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `customerId`：integer，必填。
- Request 校验：`UpdateCustomerRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{customer: array<string, mixed>, claim_summary: array<string, int>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/customers/{customerId}/status`

- **路由名**：`admin.customer.update-status`
- **用途**：启用或禁用顾客账号。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/CustomerController.php` 的 `updateStatus()`

**请求参数**
- 路径参数：
  - `customerId`：integer，必填。
- Request 校验：`UpdateCustomerStatusRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{customer_id: int, status: 'active'|'disabled'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="dashboardcontroller"></a>
### 仪表盘

控制器：`app/Modules/Admin/Http/Controllers/DashboardController.php`

#### `GET /api/admin/dashboard/overview`

- **路由名**：`admin.dashboard.overview`
- **用途**：返回管理员工作台所需的汇总数量。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/DashboardController.php` 的 `overview()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: array<string, mixed>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="employeecontroller"></a>
### 员工管理

控制器：`app/Modules/Admin/Http/Controllers/EmployeeController.php`

#### `GET /api/admin/employees`

- **路由名**：`admin.employee.index`
- **用途**：分页查询员工，并支持关键词和状态筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/EmployeeController.php` 的 `index()`

**请求参数**
- Request 校验：`EmployeeIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 列表项包含员工 `id`、姓名、昵称、手机号、`last_login_at`、角色、状态及当前门店摘要；不返回微信身份凭据。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/employees`

- **路由名**：`admin.employee.store`
- **用途**：查询员工资料及其门店成员关系。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/EmployeeController.php` 的 `store()`

**请求参数**
- Request 校验：`CreateEmployeeRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee: array<string, mixed>, stores: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/employees/{employeeId}`

- **路由名**：`admin.employee.show`
- **用途**：查询员工资料及其门店成员关系。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/EmployeeController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `employeeId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee: array<string, mixed>, stores: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/employees/{employeeId}`

- **路由名**：`admin.employee.update`
- **用途**：查询员工资料及其门店成员关系。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/EmployeeController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `employeeId`：integer，必填。
- Request 校验：`UpdateEmployeeRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee: array<string, mixed>, stores: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PUT /api/admin/employees/{employeeId}/membership`

- **路由名**：`admin.employee.membership.update`
- **用途**：查询员工资料及其门店成员关系。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/EmployeeController.php` 的 `updateMembership()`

**请求参数**
- 路径参数：
  - `employeeId`：integer，必填。
- Request 校验：`UpdateEmployeeMembershipRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee: array<string, mixed>, stores: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/employees/{employeeId}/status`

- **路由名**：`admin.employee.update-status`
- **用途**：启用或禁用员工账号。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/EmployeeController.php` 的 `updateStatus()`

**请求参数**
- 路径参数：
  - `employeeId`：integer，必填。
- Request 校验：`UpdateEmployeeStatusRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{employee_id: int, status: 'active'|'disabled'}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="garmenttaxonomycontroller"></a>
### 衣物分类

控制器：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php`

#### `GET /api/admin/garment-taxonomy`

- **路由名**：`admin.garment-taxonomy.show`
- **用途**：读取全部分类与标签选项，包含停用项和当前发布版本号。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `show()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data` 同时包含 `taxonomy` 及展开后的 `version`、`categories`、`colors`、`patterns`、`seasons`、`occasions`、`tags`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/categories`

- **路由名**：`admin.garment-taxonomy.categories.index`
- **用途**：读取分类树，包含一级分类、二级分类和停用项。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `categories()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.taxonomy` 为 `{categories, version}`，同时顶层展开 `categories`、`version`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/tags`

- **路由名**：`admin.garment-taxonomy.tags.index`
- **用途**：读取颜色、图案、季节和场合标签，包含停用项。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `tags()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.taxonomy` 为 `{tags, colors, patterns, seasons, occasions, version}`，同时顶层展开这些字段。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/categories/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.categories.show`
- **用途**：读取单个一级或二级分类选项。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `showCategory()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.option` 为 `{id, type, code, label, parent_id, status, sort_order}`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/tags/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.tags.show`
- **用途**：读取单个颜色、图案、季节或场合标签。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `showTag()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.option` 为 `{id, type, code, label, parent_id, status, sort_order}`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/garment-taxonomy/categories`

- **路由名**：`admin.garment-taxonomy.categories.store`
- **用途**：创建一级或二级分类选项。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `createCategory()`

**请求参数**
- Request 校验：`CreateGarmentTaxonomyOptionRequest`
- 分类接口仅允许 `type` 为 `category` 或 `subcategory`；未传 `type` 时，有 `parent_id` 按 `subcategory` 处理，否则按 `category` 处理。
- 字段：
  - `type`：`'sometimes' 'string' 'in:category subcategory color pattern season occasion'`
  - `parent_id`：`'sometimes' 'nullable' 'integer' 'min:1'`
  - `code`：`'required' 'string' 'max:100' 'regex:/^[a-z][a-z0-9_]*$/'`
  - `label`：`'required' 'string' 'max:120'`
  - `status`：`'sometimes' 'string' 'in:active inactive'`
  - `sort_order`：`'sometimes' 'integer' 'min:0'`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.option` 为新建选项。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/garment-taxonomy/tags`

- **路由名**：`admin.garment-taxonomy.tags.store`
- **用途**：创建颜色、图案、季节或场合标签。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `createTag()`

**请求参数**
- Request 校验：`CreateGarmentTaxonomyOptionRequest`
- 标签接口必须指定 `type` 为 `color`、`pattern`、`season` 或 `occasion`，且 `parent_id` 必须为空。
- 字段规则同分类创建接口。

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.option` 为新建选项。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PUT /api/admin/garment-taxonomy/categories/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.categories.update`
- **用途**：修改分类选项；同时注册 `PATCH` 方法。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `updateCategory()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`UpdateGarmentTaxonomyOptionRequest`
- 字段：
  - `type`：`'prohibited'`
  - `code`：`'prohibited'`
  - `label`：`'sometimes' 'string' 'max:120'`
  - `parent_id`：`'sometimes' 'nullable' 'integer' 'min:1'`
  - `status`：`'sometimes' 'string' 'in:active inactive'`
  - `sort_order`：`'sometimes' 'integer' 'min:0'`
- `label`、`parent_id`、`status`、`sort_order` 至少提供一个；只有二级分类可以设置 `parent_id`。

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.option` 为更新后的选项。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PUT /api/admin/garment-taxonomy/tags/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.tags.update`
- **用途**：修改标签选项；同时注册 `PATCH` 方法。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `updateTag()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`UpdateGarmentTaxonomyOptionRequest`
- 字段规则同分类修改接口；标签不可设置 `parent_id`。

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.option` 为更新后的选项。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/admin/garment-taxonomy/categories/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.categories.destroy`
- **用途**：删除未被业务引用的分类选项。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `deleteCategory()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array|JsonResponse`
- 删除成功时 `data.option` 为被删除选项；仍被引用时返回 `ret=409`，`msg` 说明原因，`data` 包含 `message`、`option`、`references`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/admin/garment-taxonomy/tags/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.tags.destroy`
- **用途**：删除未被业务引用的标签选项。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `deleteTag()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array|JsonResponse`
- 与删除分类相同：成功返回被删除选项，被引用时返回 `ret=409`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/garment-taxonomy/categories/reorder`

- **路由名**：`admin.garment-taxonomy.categories.reorder`
- **用途**：调整一级或指定父级下的二级分类排序；同时注册 `PUT` 方法。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `reorderCategories()`

**请求参数**
- Request 校验：`ReorderGarmentTaxonomyOptionsRequest`
- 字段：
  - `type`：`'sometimes' 'string' 'in:category subcategory color pattern season occasion'`
  - `parent_id`：`'sometimes' 'nullable' 'integer' 'min:1'`
  - `ids`：`'required' 'array' 'min:1'`
  - `ids.*`：`'required' 'integer' 'min:1' 'distinct'`
- 分类排序仅允许 `category` 或 `subcategory`；`subcategory` 排序需提供对应 `parent_id`。

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.categories` 为排序后的分类树。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/garment-taxonomy/tags/reorder`

- **路由名**：`admin.garment-taxonomy.tags.reorder`
- **用途**：调整标签排序；同时注册 `PUT` 方法。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `reorderTags()`

**请求参数**
- Request 校验：`ReorderGarmentTaxonomyOptionsRequest`
- 字段规则同分类排序接口；必须指定 `type` 为 `color`、`pattern`、`season` 或 `occasion`。

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data.tags` 为排序后的标签分组。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/categories/{taxonomyId}/references`

- **路由名**：`admin.garment-taxonomy.categories.references`
- **用途**：统计分类选项被衣物、搭配快照、AI 任务和顾客偏好引用的数量。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `categoryReferences()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data` 为 `{option, references, count}`；`references` 每项为 `{resource, count, sample_ids}`，可能包含 `subcategories`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/tags/{taxonomyId}/references`

- **路由名**：`admin.garment-taxonomy.tags.references`
- **用途**：统计标签选项被引用的数量。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `tagReferences()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data` 为 `{option, references, count}`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/garment-taxonomy/references/{taxonomyId}`

- **路由名**：`admin.garment-taxonomy.references`
- **用途**：按选项编号查询任意分类或标签的引用情况。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/GarmentTaxonomyController.php` 的 `references()`

**请求参数**
- 路径参数：
  - `taxonomyId`：integer，必填。
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array<string, mixed>`
- `data` 为 `{option, references, count}`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="healthcontroller"></a>
### 系统健康

控制器：`app/Modules/Admin/Http/Controllers/HealthController.php`

#### `GET /api/admin/health`

- **路由名**：`admin.health`
- **用途**：确认后台路由和服务可用。
- **鉴权**：`api`
- **实现**：`app/Modules/Admin/Http/Controllers/HealthController.php` 的 `show()`

**请求参数**
- 无请求参数。

**响应结果**
- 控制器声明：`array{module: string}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="serviceclaimcontroller"></a>
### 服务领取

控制器：`app/Modules/Admin/Http/Controllers/ServiceClaimController.php`

#### `GET /api/admin/service-claims`

- **路由名**：`admin.service-claim.index`
- **用途**：分页查询服务领取记录，并支持按关联编号筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/ServiceClaimController.php` 的 `index()`

**请求参数**
- Request 校验：`ServiceClaimIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/service-claims/{claimId}`

- **路由名**：`admin.service-claim.show`
- **用途**：查询服务领取记录及关联的服务和顾客摘要。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/ServiceClaimController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `claimId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{claim: array<string, mixed>, service: array<string, mixed>, customer: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="storecontroller"></a>
### 门店管理

控制器：`app/Modules/Admin/Http/Controllers/StoreController.php`

#### `GET /api/admin/stores`

- **路由名**：`admin.store.index`
- **用途**：分页查询门店，并支持按关键词筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/StoreController.php` 的 `index()`

**请求参数**
- Request 校验：`StoreIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 列表项包含门店 `id`、`name`、`status`、店长摘要、有效员工数、创建时间及 `subscription`；订阅存在时包含套餐快照名称和 `expires_at`，未订阅时为 `null`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/stores`

- **路由名**：`admin.store.create`
- **用途**：创建门店。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/StoreController.php` 的 `create()`

**请求参数**
- Request 校验：`CreateStoreRequest`
- 字段：
  - `name`：必填，门店名称，最大 200 字符。
  - `manager_name`：可选，店长姓名，最大 100 字符；与 `manager_mobile` 必须同时填写。
  - `manager_mobile`：可选，店长手机号，格式为 `+?` 加 7-20 位数字；与 `manager_name` 必须同时填写。

未传店长资料时创建无店长门店。传入店长资料时会同步创建或关联员工账号、店长角色和门店成员关系；冲突或员工已属于其他门店时不写入部分数据。

**响应结果**
- 控制器声明：`array{0: int, 1: array{store: array<string, mixed>}}`
- 门店对象包含 `manager`：已设置店长时为 `{ name, mobile }`，未设置店长时为 `null`；不返回认证凭据或其他员工敏感字段。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/stores/{storeId}`

- **路由名**：`admin.store.show`
- **用途**：查询门店详情及成员状态汇总。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/StoreController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `storeId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{store: array<string, mixed>, membership_summary: array<string, int>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/stores/{storeId}`

- **路由名**：`admin.store.update`
- **用途**：更新门店名称，保留原有成员及业务关联。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/StoreController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `storeId`：integer，必填。
- Request 校验：`UpdateStoreRequest`
- 字段：
  - `name`：可选，门店名称，最大 200 字符。
  - `manager_name`：可选，店长姓名，最大 100 字符；与 `manager_mobile` 必须同时填写。
  - `manager_mobile`：可选，店长手机号，格式为 `+?` 加 7-20 位数字；与 `manager_name` 必须同时填写。

至少提供 `name` 或一组店长资料。更新店长资料时保留门店创建者和既有成员、业务历史，店长交接以事务方式同步员工角色和门店成员关系。

**响应结果**
- 控制器声明：`array{0: int, 1: string|array<string, mixed>}`
- 门店对象包含 `manager`：已设置店长时为 `{ name, mobile }`，未设置店长时为 `null`；不返回认证凭据或其他员工敏感字段。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/stores/{storeId}/status`

- **路由名**：`admin.store.update-status`
- **用途**：更新门店状态并记录审计变更。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/StoreController.php` 的 `updateStatus()`

**请求参数**
- 路径参数：
  - `storeId`：integer，必填。
- Request 校验：`UpdateStoreStatusRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string|array{store_id: int, status: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="subscriptionplancontroller"></a>
### 订阅套餐

控制器：`app/Modules/Admin/Http/Controllers/SubscriptionPlanController.php`

#### `GET /api/admin/subscription-plans`

- **路由名**：`admin.subscription-plan.index`
- **用途**：分页查询订阅套餐目录，可按状态筛选。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SubscriptionPlanController.php` 的 `index()`

**请求参数**
- Request 校验：`SubscriptionPlanIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`

**响应结果**
- 控制器声明：`LengthAwarePaginator<int, array<string, mixed>>|array<string, mixed>`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/subscription-plans`

- **路由名**：`admin.subscription-plan.store`
- **用途**：创建订阅套餐。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SubscriptionPlanController.php` 的 `store()`

**请求参数**
- Request 校验：`SaveSubscriptionPlanRequest`

**响应结果**
- 控制器声明：`LengthAwarePaginator<int, array<string, mixed>>|array<string, mixed>`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/admin/subscription-plans/{planId}`

- **路由名**：`admin.subscription-plan.show`
- **用途**：查询订阅套餐详情。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SubscriptionPlanController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `planId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`SubscriptionPlan|array<string, mixed>`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/subscription-plans/{planId}`

- **路由名**：`admin.subscription-plan.update`
- **用途**：更新订阅套餐并记录审计变更。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SubscriptionPlanController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `planId`：integer，必填。
- Request 校验：`SaveSubscriptionPlanRequest`

**响应结果**
- 控制器声明：`SubscriptionPlan|array<string, mixed>`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="systemcontroller"></a>
### 系统与文件

控制器：`app/Modules/Admin/Http/Controllers/SystemController.php`

#### `GET /api/admin/system/profile`

- **路由名**：`admin.system.profile`
- **用途**：查询当前管理员个人信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SystemController.php` 的 `showProfile()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{admin: array{id: int, name: string|null, nickname: string|null, mobile: string|null}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/admin/system/profile`

- **路由名**：`admin.system.update-profile`
- **用途**：设置当前管理员个人信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SystemController.php` 的 `updateProfile()`

**请求参数**
- Request 校验：`UpdateProfileRequest`
- 字段：
  - `name`：`'sometimes' 'nullable' 'string' 'max:100'`
  - `nickname`：`'sometimes' 'nullable' 'string' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{admin: array{id: int, name: string|null, nickname: string|null}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/admin/system/upload`

- **路由名**：`admin.system.upload-file`
- **用途**：上传管理员允许使用的文件。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureAdministrator`
- **实现**：`app/Modules/Admin/Http/Controllers/SystemController.php` 的 `uploadFile()`

**请求参数**
- Request 校验：`UploadFileRequest`
- 字段：
  - `file`：`'required' 'file' 'image' 'mimes:jpg jpeg png webp' 'extensions:jpg jpeg png webp' 'max:10240'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{mimeType: string|null, size: int, lastModified: int, visibility: string, url: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

## 维护说明

- 路由、参数或控制器返回结构变更时，应同步更新本文件。
- 本文件只记录当前已注册接口；未注册的计划接口不列入索引。
