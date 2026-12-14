import type { CustomRequestOptions, HttpError, IResponse } from '@/http/types'
import { useTokenStore } from '@/store/token'
import { handleAuthenticationExpired } from '@/utils/auth'
import { createHttpError, getBusinessErrorType, getResponseMessage, HttpErrorType, isSuccessResultCode, ResultEnum, ShowMessage } from './tools/enum'

export function http<T>(options: CustomRequestOptions) {
  const requestToken = useTokenStore().validToken || null
  return new Promise<T>((resolve, reject) => {
    uni.request({
      ...options,
      method: options.method as UniApp.RequestOptions['method'],
      dataType: 'json',
      // #ifndef MP-WEIXIN
      responseType: 'json',
      // #endif
      success: (res) => {
        const responseData = res.data as Partial<IResponse<T>> | undefined
        const code = responseData?.ret ?? responseData?.code

        if (res.statusCode === 401 || code === ResultEnum.Unauthorized) {
          const message = getResponseMessage(responseData, '登录已过期，请重新登录')
          handleAuthenticationExpired({
            statusCode: res.statusCode,
            responseData,
            requestToken,
            message,
            showToast: !options.hideErrorToast,
          })
          const error = createHttpError({
            type: HttpErrorType.Auth,
            code,
            statusCode: res.statusCode,
            message,
            data: responseData?.data,
            raw: res,
          })
          return reject(error)
        }

        if (res.statusCode >= 200 && res.statusCode < 300) {
          if (!isSuccessResultCode(code)) {
            const httpError = createHttpError({
              type: getBusinessErrorType(code),
              code,
              statusCode: res.statusCode,
              message: getResponseMessage(responseData),
              data: responseData?.data,
              raw: responseData,
            })

            if (!options.hideErrorToast) {
              uni.showToast({ icon: 'none', title: httpError.message })
            }
            return reject(httpError)
          }
          return resolve(responseData?.data as T)
        }

        const errorType = res.statusCode === 403
          ? HttpErrorType.Forbidden
          : res.statusCode === 422
            ? HttpErrorType.Validation
            : HttpErrorType.Http
        const httpError = createHttpError({
          type: errorType,
          code,
          statusCode: res.statusCode,
          message: getResponseMessage(responseData, ShowMessage(res.statusCode)),
          data: responseData?.data,
          raw: res,
        })

        if (!options.hideErrorToast) {
          uni.showToast({ icon: 'none', title: httpError.message })
        }
        reject(httpError)
      },
      fail(err) {
        const httpError = createHttpError({
          type: HttpErrorType.Network,
          message: '网络错误，换个网络试试',
          raw: err,
        } satisfies HttpError)

        if (!options.hideErrorToast) {
          uni.showToast({ icon: 'none', title: httpError.message })
        }
        reject(httpError)
      },
    })
  })
}

export function httpGet<T>(url: string, query?: Record<string, any>, header?: Record<string, any>, options?: Partial<CustomRequestOptions>) {
  return http<T>({
    url,
    query,
    method: 'GET',
    header,
    ...options,
  })
}

export function httpPost<T>(url: string, data?: Record<string, any>, query?: Record<string, any>, header?: Record<string, any>, options?: Partial<CustomRequestOptions>) {
  return http<T>({
    url,
    query,
    data,
    method: 'POST',
    header,
    ...options,
  })
}

export function httpPut<T>(url: string, data?: Record<string, any>, query?: Record<string, any>, header?: Record<string, any>, options?: Partial<CustomRequestOptions>) {
  return http<T>({
    url,
    data,
    query,
    method: 'PUT',
    header,
    ...options,
  })
}

export function httpPatch<T>(url: string, data?: Record<string, any>, query?: Record<string, any>, header?: Record<string, any>, options?: Partial<CustomRequestOptions>) {
  return http<T>({
    url,
    data,
    query,
    method: 'PATCH',
    header,
    ...options,
  })
}

export function httpDelete<T>(url: string, query?: Record<string, any>, header?: Record<string, any>, options?: Partial<CustomRequestOptions>) {
  return http<T>({
    url,
    query,
    method: 'DELETE',
    header,
    ...options,
  })
}

http.get = httpGet
http.post = httpPost
http.put = httpPut
http.patch = httpPatch
http.delete = httpDelete

http.Get = httpGet
http.Post = httpPost
http.Put = httpPut
http.Patch = httpPatch
http.Delete = httpDelete
