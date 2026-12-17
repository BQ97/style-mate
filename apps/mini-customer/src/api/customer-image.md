# 客户端公开图片接入

`useCustomerImage()` 在组件作用域中使用，先 `choose()` 再 `upload()`；界面根据 `state.status`、`progress`、`error` 展示选择、上传、取消及重试状态。仅 `succeeded` 时将 `state.imagePath` 相对路径提交给业务接口；`localPath` 只供当前会话临时预览。失败可再次调用 `upload()`，重新选择调用 `choose()`，取消调用 `cancel()`，移除图片调用 `reset()`。未选图时允许手动入橱，依赖图片的操作应提示补图。

图片展示使用 `publicImageUrl(公开磁盘基础地址, 相对路径)`，基础地址由部署明确提供，如 `https://example.com/storage` 或仅用于本地开发的 `http://style-mate.test/storage`，不能从 API 路径猜测。HTTP 会以明文传输，仅限受控开发环境；线上部署应使用 HTTPS。微信后台需配置上传和图片下载合法域名，以及所需隐私协议。页面需展示 `IMAGE_PRIVACY_NOTICE`；持有直链者无需认证即可访问，不要记录或分享链接。

helper 通过现有 `uni.uploadFile` 拦截器拼接请求地址、注入认证，并由拦截器统一处理登录失效。当前使用响应式有效 token 变化清理本地状态并取消在途上传；业务页面和其它独立预览缓存仍需在账号切换、退出及销毁时清理，测试应覆盖认证实现变更。取消仅中止客户端请求，不能保证服务端已接收文件被删除。

衣橱新增/编辑页已接入。上传请求使用 `/customer/system/upload`，与认证接口一致；`VITE_SERVER_BASEURL` 需包含后端统一前缀（如 `http://style-mate.test/api`），API 模块路径以 `/customer/...` 开头。接入时需配置服务基址及公开磁盘映射，并在微信开发者工具和真机验证选择、格式、进度、失败重试、账号切换及图片访问；相同文件可能共用公开存储。
