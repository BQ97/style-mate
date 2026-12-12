# 真实 AI 任务接口契约

本文件对应 GitHub Issue #7，仅描述衣物识别、搭配方案、假人展示图和本人虚拟试穿的服务端结果。所有接口沿用 HTTP 200 与 `ret/data/msg` 业务响应；以下示例只展示 `data`。

## 状态与结果

创建任务返回 `{"task_id": 101, "status": "pending", "is_simulated": false}`。状态仅为 `pending → processing → succeeded|failed`；读取任务时，未成功的 `result` 为 `null`，未失败的 `error_code` 和 `error_message` 为 `null`。同一发起人对相同输入的进行中任务重复提交，返回同一任务 ID；终态任务允许重新发起。

识别任务由 `task_type=recognition` 表示。成功结果示例：

```json
{"attributes":{"category":"tops","subcategory":null,"color":"blue","secondary_color":null,"pattern":null,"seasons":["winter"],"occasions":[],"brand":null,"size":null,"price":null},"confidence":{"category":0.95,"subcategory":0.8,"color":0.9,"secondary_color":0.8,"pattern":0.8,"seasons":0.9,"occasions":0.8},"needs_review":false}
```

识别结果仅是候选。人工确认时必须使用同一发起人的成功任务和原图；一个任务只能确认入橱一次，衣物软删除后也不能重放。

搭配方案任务由 `task_type=outfit` 与 `input.operation=plan` 表示。成功结果示例：

```json
{"items":[{"garment_id":12,"position":1,"reason":"上衣与裤装颜色协调"},{"garment_id":18,"position":2,"reason":"适合当前场合"}],"description":"适合日常通勤的两件套"}
```

服务端只接受发起人有权使用、仍可选且真实存在的衣物 ID，检查重复 ID、顺序、排除颜色和预算。结果可以保存为方案；保存后的单品快照与后续衣物编辑分离。

假人展示图任务由 `task_type=outfit`、`input.operation=mannequin_render` 与 `outfit_id` 表示。仅已保存且可见的方案可发起；成功结果示例：

```json
{"image_ref":"generated/mannequin/101/12345678-1234-1234-1234-123456789abc.png"}
```

方案组合指纹变化时，旧任务失败为 `stale_outfit`，不覆盖现有方案图。失败不删除方案。图片引用是 `public` 磁盘内的相对地址；图片直链不经过业务接口认证。

试穿任务由 `task_type=try_on` 与 `input.operation=try_on` 表示。输入必须提供方案 ID 或 1–4 个衣物 ID，以及本人照片的上传相对地址；不校验上传者。成功结果示例：

```json
{"image_ref":"generated/try_on/102/12345678-1234-1234-1234-123456789abc.png"}
```

试穿历史、任务状态和结果仅发起人可读；任务输入中的本人照片引用不在任务查询响应中返回。删除任务时删除结果图，但上传原图可能被其他业务共用，不随任务自动删除。当前没有图片预览或删除接口，上传使用 `POST /api/{admin|employee|customer}/system/upload`，保存响应 `data.url` 原值。图片统一存储于 `public` 磁盘。

## 失败与队列

失败读取示例：`{"task_id":101,"status":"failed","result":null,"error_code":"provider_error","error_message":"图片生成服务暂时不可用，请稍后重试。"}`。任务失败码包括 `source_unavailable`、`stale_outfit`、`invalid_model_output`、`budget_exceeded`、`provider_error` 和 `storage_error`，具体错误消息按任务类型提供。队列或供应商能力、模型配置不符合要求时，创建接口返回业务码 `503`，不创建任务。

任务最多尝试 3 次，退避 5 秒、30 秒；供应商调用超时 45 秒，worker 超时 60 秒。数据库等支持 `retry_after` 的队列连接必须将其设为大于 60 秒。生产环境拒绝 `sync` 队列。当前接口不会自动阻止未验收的图片供应商调用；上线前部署方必须完成目标模型的保真与隐私验收，并配置 API Key 和异步 worker。概念图不能作为准确试穿结果。
