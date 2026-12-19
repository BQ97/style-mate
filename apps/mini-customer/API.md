# 客户端 API

客户接口，提供个人认证、个人衣橱、衣物识别、门店商品、搭配方案、收藏、服务领取和虚拟试穿能力。

> 文档来源：`apps/style-mate-api/app/Modules/Customer/Http/Controllers` 的属性路由、Request 校验规则和控制器返回类型。

## 通用约定

- API 前缀：`/api`。除健康检查和登录外，接口按路由中声明的 `auth:sanctum` 和角色中间件鉴权。
- 业务响应统一为 `{"ret": 200, "data": ..., "msg": "ok"}`；受控业务错误通常仍使用 HTTP 200，通过 `ret` 表示业务码。
- 分页参数通常为 `per_page`（必填，1–100）和 `current_page`（可选，默认 1）；部分列表接口还有模块专属筛选参数。
- 路径参数会由 `RouteParametersRequest` 校验为正整数；领取令牌为字符串。

## 模块索引

- [衣物识别](#recognitioncontroller)：2 个接口
- [认证](#commoncontroller)：2 个接口
- [服务领取](#claimcontroller)：2 个接口
- [系统健康](#healthcontroller)：1 个接口
- [搭配方案](#outfitcontroller)：12 个接口
- [门店商品](#productcontroller)：1 个接口
- [个人系统](#systemcontroller)：7 个接口
- [虚拟试穿](#tryoncontroller)：5 个接口
- [衣橱管理](#wardrobecontroller)：5 个接口

## 接口详情

<a id="recognitioncontroller"></a>
### 衣物识别

控制器：`app/Modules/Customer/Http/Controllers/RecognitionController.php`

#### `GET /api/customer/ai-tasks/{taskId}`

- **路由名**：`customer.recognition.show`
- **用途**：查询个人衣物识别任务及候选标签。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/RecognitionController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- `result` 中的分类与标签同时返回稳定 ID、`code` 和展示名称（如 `category_id`、`category`、`category_label`）；无法匹配发布规则时对应 ID 为 `null`，并返回 `needs_review=true`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/wardrobe/recognition-tasks`

- **路由名**：`customer.recognition.store`
- **用途**：创建个人衣物识别任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/RecognitionController.php` 的 `store()`

**请求参数**
- Request 校验：`RecognitionTaskRequest`
- 字段：
  - `file`：可选 multipart 图片文件（与 `image_ref` 二选一）；支持 JPG、JPEG、PNG、WebP，最大 10 MB。直接上传时由该接口保存图片并创建识别任务。
  - `image_ref`：`'required' 'string' 'max:2048'`

**响应结果**
- 控制器声明：引用创建返回 `task_id`、`status`、`is_simulated`；文件上传创建还返回 `image_url`（识别使用的图片引用）。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="commoncontroller"></a>
### 认证

控制器：`app/Modules/Customer/Http/Controllers/CommonController.php`

#### `POST /api/customer/auth/logout`

- **路由名**：`customer.common.logout`
- **用途**：退出登录，撤销当前 Sanctum Token。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/CommonController.php` 的 `logout()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{revoked: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/auth/wechat/phone-login`

- **路由名**：`customer.common.login`
- **用途**：登录，使用微信手机号一键登录并签发 Sanctum Token。
- **鉴权**：`api`
- **实现**：`app/Modules/Customer/Http/Controllers/CommonController.php` 的 `login()`

**请求参数**
- Request 校验：`WechatPhoneLoginRequest`
- 字段：
  - `login_code`：`'required' 'string' 'max:255'`
  - `phone_code`：`'required' 'string' 'max:255'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{access_token: string, token_type: 'Bearer', mobile_update_required: bool, customer: array{id: int, name: string|null}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="claimcontroller"></a>
### 服务领取

控制器：`app/Modules/Customer/Http/Controllers/ClaimController.php`

#### `GET /api/customer/claim-links/{token}`

- **路由名**：`customer.claim.preview`
- **用途**：已登录顾客预览服务领取入口的有限信息，不返回顾客隐私资料。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/ClaimController.php` 的 `preview()`

**请求参数**
- 路径参数：
  - `token`：string，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{service_id: int, store_name: string, expires_at: string, available: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/claim-links/{token}/claim`

- **路由名**：`customer.claim.claim`
- **用途**：消费者登录后主动确认领取服务方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/ClaimController.php` 的 `claim()`

**请求参数**
- 路径参数：
  - `token`：string，必填。
- Request 校验：`ClaimRequest`
- 字段：
  - `confirmed`：`'required' 'accepted'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{claim_id: int, service_id: int, outfit_id: int, claimed_at: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="healthcontroller"></a>
### 系统健康

控制器：`app/Modules/Customer/Http/Controllers/HealthController.php`

#### `GET /api/customer/health`

- **路由名**：`customer.health`
- **用途**：检查客户端 API 模块是否可用。
- **鉴权**：`api`
- **实现**：`app/Modules/Customer/Http/Controllers/HealthController.php` 的 `show()`

**请求参数**
- 无请求参数。

**响应结果**
- 控制器声明：`array{module: string}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="outfitcontroller"></a>
### 搭配方案

控制器：`app/Modules/Customer/Http/Controllers/OutfitController.php`

#### `POST /api/customer/outfit-generations`

- **路由名**：`customer.outfit.generate`
- **用途**：创建个人搭配方案生成任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `generate()`

**请求参数**
- Request 校验：`OutfitGenerationRequest`
- 字段：
  - `source`：`'required' 'in:personal_wardrobe store_products mixed'`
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

#### `GET /api/customer/outfit-generations/{taskId}`

- **路由名**：`customer.outfit.generation`
- **用途**：查询搭配生成任务状态和结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `showGeneration()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/outfit-renders/{taskId}`

- **路由名**：`customer.outfit.render-status`
- **用途**：查询本人发起的假人穿搭展示图任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `showRender()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, result: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/outfits`

- **路由名**：`customer.outfit.index`
- **用途**：查询当前消费者保存的搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `index()`

**请求参数**
- Request 校验：`OutfitIndexRequest`
- 字段：
  - `page`：`'sometimes' 'integer' 'min:1'`
  - `current_page`：`'sometimes' 'integer' 'min:1'`
  - `per_page`：`'required' 'integer' 'min:1' 'max:100'`
  - `status`：`'sometimes' 'in:draft saved'`
  - `favorited`：`'sometimes' 'boolean'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/outfits`

- **路由名**：`customer.outfit.store`
- **用途**：Persist a selected personal outfit as an editable draft.
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `store()`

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
- 控制器声明：`array{0: int, 1: string|array<string, mixed>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/customer/outfits/{outfitId}`

- **路由名**：`customer.outfit.destroy`
- **用途**：删除当前消费者个人搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `destroy()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, deleted: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/outfits/{outfitId}`

- **路由名**：`customer.outfit.show`
- **用途**：查询个人搭配方案详情。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>, items: list<array<string, mixed>>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/customer/outfits/{outfitId}`

- **路由名**：`customer.outfit.update`
- **用途**：修改当前消费者个人搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `update()`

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

#### `DELETE /api/customer/outfits/{outfitId}/favorites`

- **路由名**：`customer.outfit.unfavorite`
- **用途**：取消收藏个人搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `unfavorite()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, favorited: bool, favorited_at: Carbon|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/outfits/{outfitId}/favorites`

- **路由名**：`customer.outfit.favorite`
- **用途**：收藏个人搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `favorite()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit_id: int, favorited: bool, favorited_at: Carbon|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/outfits/{outfitId}/mannequin-renders`

- **路由名**：`customer.outfit.render`
- **用途**：基于已选方案创建假人穿搭展示图任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `render()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/outfits/{outfitId}/save`

- **路由名**：`customer.outfit.save`
- **用途**：修改当前消费者个人搭配方案。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/OutfitController.php` 的 `save()`

**请求参数**
- 路径参数：
  - `outfitId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{outfit: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="productcontroller"></a>
### 门店商品

控制器：`app/Modules/Customer/Http/Controllers/ProductController.php`

#### `GET /api/customer/products`

- **路由名**：`customer.products.index`
- **用途**：List available products from stores whose service the customer has claimed.
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/ProductController.php` 的 `index()`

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
- 控制器声明：`array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

<a id="systemcontroller"></a>
### 个人系统

控制器：`app/Modules/Customer/Http/Controllers/SystemController.php`

#### `GET /api/customer/system/taxonomy`

- **路由名**：`customer.system.taxonomy`
- **用途**：读取当前发布的衣物分类与标签选项，供衣橱录入、筛选与偏好选择使用。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `taxonomy()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string|array<string, mixed>}`
- 成功时 `data.taxonomy` 为当前发布版本，包含 `version`、`categories`（含 `subcategories`）、`colors`、`patterns`、`seasons`、`occasions` 和 `tags`。
- 尚未发布分类规则时返回 `ret=503`，`msg="衣物分类规则尚未发布，请稍后重试。"`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/system/daily-usage`

- **路由名**：`customer.system.daily-usage`
- **用途**：查询当前顾客的 AI 任务日额度使用情况。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `dailyUsage()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: array{limit: int, used: int, remaining: int, resets_at: string}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/system/preferences`

- **路由名**：`customer.system.preferences`
- **用途**：查询当前消费者穿搭偏好。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `showPreferences()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{preferences: array<string, mixed>}}`
- `preferences` 同时返回 ID 字段（`occasion_ids`、`preferred_color_ids`、`avoided_color_ids`、`season_ids`）、展示名称字段（`occasion_labels`、`preferred_color_labels`、`avoided_color_labels`、`season_labels`）及兼容的旧 code 数组（`occasions`、`preferred_colors`、`avoided_colors`、`seasons`），另含 `styles`、`budget_max`、`size_preferences`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/customer/system/preferences`

- **路由名**：`customer.system.update-preferences`
- **用途**：设置当前消费者穿搭偏好。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `updatePreferences()`

**请求参数**
- Request 校验：`UpdatePreferencesRequest`
- 字段：
  - `occasion_ids`：`'sometimes' 'nullable' 'array' 'max:20'`，元素须为互不重复的启用场合 ID。
  - `styles`：`'sometimes' 'nullable' 'array' 'max:20'`，元素为 `'string' 'max:100'`。
  - `preferred_color_ids`：`'sometimes' 'nullable' 'array' 'max:20'`，元素须为互不重复的启用颜色 ID。
  - `avoided_color_ids`：`'sometimes' 'nullable' 'array' 'max:20'`，元素须为互不重复的启用颜色 ID。
  - `season_ids`：`'sometimes' 'nullable' 'array' 'max:4'`，元素须为互不重复的启用季节 ID。
  - `budget_max`：`'sometimes' 'nullable' 'numeric' 'min:0' 'max:9999999999.99'`
  - `size_preferences`：`'sometimes' 'nullable' 'array' 'max:20'`，元素为 `'string' 'max:50'`。

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{preferences: array<string, mixed>}}`
- `preferences` 字段与查询偏好接口一致。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/system/profile`

- **路由名**：`customer.system.profile`
- **用途**：查询当前消费者个人信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `showProfile()`

**请求参数**
- Request 校验：`BasicRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{customer: array{id: int, name: string|null, nickname: string|null, mobile: string|null}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/customer/system/profile`

- **路由名**：`customer.system.update-profile`
- **用途**：设置当前消费者个人信息。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `updateProfile()`

**请求参数**
- Request 校验：`UpdateProfileRequest`
- 字段：
  - `name`：`'sometimes' 'nullable' 'string' 'max:100'`
  - `nickname`：`'sometimes' 'nullable' 'string' 'max:100'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{customer: array{id: int, name: string|null, nickname: string|null}}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/system/upload`

- **路由名**：`customer.system.upload-file`
- **用途**：上传消费者允许使用的文件。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/SystemController.php` 的 `uploadFile()`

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

控制器：`app/Modules/Customer/Http/Controllers/TryOnController.php`

#### `GET /api/customer/try-on/tasks`

- **路由名**：`customer.try-on.index`
- **用途**：查询当前消费者创建的试穿任务历史。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/TryOnController.php` 的 `index()`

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

#### `POST /api/customer/try-on/tasks`

- **路由名**：`customer.try-on.store`
- **用途**：创建当前消费者的虚拟试穿任务。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/TryOnController.php` 的 `store()`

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

#### `DELETE /api/customer/try-on/tasks/{taskId}`

- **路由名**：`customer.try-on.destroy`
- **用途**：删除当前消费者自己的试穿任务或结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/TryOnController.php` 的 `destroy()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, deleted: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/try-on/tasks/{taskId}`

- **路由名**：`customer.try-on.show`
- **用途**：查询当前消费者试穿任务及结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/TryOnController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, status: string, subject_id: int|null, binding_status: string, result: array<string, mixed>|null}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。
- `binding_status` 为 `bound`、`replacement_pending`、`dismissed`、`none` 或 `not_applicable`；确认待换绑基于任务提交时记录的默认主体快照。

#### `POST /api/customer/try-on/tasks/{taskId}/dismiss-binding`

- **路由名**：`customer.try-on.dismiss-binding`
- **用途**：记录消费者拒绝本次试穿产生的默认主体换绑提示，重新打开任务时不再重复提示。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/TryOnController.php` 的 `dismissBinding()`

**请求参数**
- 路径参数：
  - `taskId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{task_id: int, binding_status: string}}`
- 成功外层：`ret=200`，`data.binding_status` 为 `dismissed`。
- 无对应待确认换绑状态时返回业务错误码 `409`。

<a id="wardrobecontroller"></a>
### 衣橱管理

控制器：`app/Modules/Customer/Http/Controllers/WardrobeController.php`

#### `GET /api/customer/wardrobe/items`

- **路由名**：`customer.wardrobe.index`
- **用途**：查询当前消费者个人衣橱。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/WardrobeController.php` 的 `index()`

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
  - `source`：`'sometimes' 'in:manual recognition'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: LengthAwarePaginator<int, array<string, mixed>>}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `POST /api/customer/wardrobe/items`

- **路由名**：`customer.wardrobe.store`
- **用途**：新增个人衣物或保存已确认的识别结果。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/WardrobeController.php` 的 `store()`

**请求参数**
- Request 校验：`StoreGarmentRequest`
- `image_ref` 必填且必须存在于私有图片存储中。
- `recognition_task_id` 可空；提供时任务必须成功且与图片、账号归属匹配，同一任务不可重复关联。
- `source=recognition` 不再要求必须提供识别任务，旧值仅保持兼容；最终衣物属性以本次提交内容为准。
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
  - `source`：`'required' 'in:manual recognition'`
  - `size`：`'nullable' 'string' 'max:50'`
  - `brand`：`'nullable' 'string' 'max:100'`
  - `price`：`'nullable' 'numeric' 'min:0'`
  - `notes`：`'nullable' 'string' 'max:5000'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}`
- `garment` 返回 `category_id`/`category`/`category_label` 等 ID、code、label 三元组，列表型标签返回 `season_ids`/`seasons`/`season_labels` 与 `occasion_ids`/`occasions`/`occasion_labels`。
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `DELETE /api/customer/wardrobe/items/{garmentId}`

- **路由名**：`customer.wardrobe.destroy`
- **用途**：删除当前消费者个人衣物。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/WardrobeController.php` 的 `destroy()`

**请求参数**
- 路径参数：
  - `garmentId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment_id: int, deleted: bool}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `GET /api/customer/wardrobe/items/{garmentId}`

- **路由名**：`customer.wardrobe.show`
- **用途**：查询当前消费者个人衣物详情。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/WardrobeController.php` 的 `show()`

**请求参数**
- 路径参数：
  - `garmentId`：integer，必填。
- Request 校验：`RouteParametersRequest`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

#### `PATCH /api/customer/wardrobe/items/{garmentId}`

- **路由名**：`customer.wardrobe.update`
- **用途**：修改当前消费者个人衣物。
- **鉴权**：`api、Illuminate\Auth\Middleware\Authenticate:sanctum、App\Http\Middleware\EnsureCustomer`
- **实现**：`app/Modules/Customer/Http/Controllers/WardrobeController.php` 的 `update()`

**请求参数**
- 路径参数：
  - `garmentId`：integer，必填。
- Request 校验：`UpdateGarmentRequest`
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
  - `notes`：`'sometimes' 'nullable' 'string' 'max:5000'`

**响应结果**
- 控制器声明：`array{0: int, 1: string}|array{0: int, 1: array{garment: array<string, mixed>}}`
- 成功外层：`ret=200`，`data` 为上述业务结果，`msg="ok"`。
- 失败外层：`ret` 为业务错误码，`msg` 为错误说明；具体字段以实际错误分支为准。

## 维护说明

- 路由、参数或控制器返回结构变更时，应同步更新本文件。
- 本文件只记录当前已注册接口；未注册的计划接口不列入索引。
