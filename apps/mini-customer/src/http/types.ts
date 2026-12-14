/**
 * 在 uniapp 的 RequestOptions 和 IUniUploadFileOptions 基础上，添加自定义参数
 */
export type CustomRequestOptions = Omit<UniApp.RequestOptions, 'method'> & {
  /** uni.request 的声明遗漏了服务端使用的 PATCH method */
  method?: NonNullable<UniApp.RequestOptions['method']> | 'PATCH'
  query?: Record<string, any>
  /** 出错时是否隐藏错误提示 */
  hideErrorToast?: boolean
} & IUniUploadFileOptions // 添加uni.uploadFile参数类型

/** 主要提供给 openapi-ts-request 生成的代码使用 */
export type CustomRequestOptions_ = Omit<CustomRequestOptions, 'url'>

export interface HttpRequestResult<T> {
  promise: Promise<T>
  requestTask: UniApp.RequestTask
}

export interface HttpError<T = any> {
  type: 'business' | 'auth' | 'forbidden' | 'validation' | 'http' | 'network'
  code?: number
  statusCode?: number
  message: string
  data?: T
  raw?: unknown
}

// 通用响应格式（兼容客户 API 的 ret/data/msg 与旧接口的 code/data/message）
export interface IResponse<T = unknown> {
  ret?: number
  code?: number
  data: T
  message?: string
  msg?: string
  [key: string]: unknown
}

// 分页请求参数
export interface PageParams {
  page: number
  pageSize: number
  [key: string]: any
}

// 分页响应数据
export interface PageResult<T> {
  list: T[]
  total: number
  page: number
  pageSize: number
}
