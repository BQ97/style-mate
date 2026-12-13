import { http } from "@/utils/http/axios";
import { Result as BasicResponseModel } from "@/utils/http/axios/types";

/**
 * @description: 获取用户信息
 */
export function getUserInfo() {
  return http.request({
    url: "auth/profile",
    method: "GET",
  });
}

/**
 * @description: 用户登录
 */
export function login(params) {
  const res = http.request<BasicResponseModel>(
    {
      url: "auth/login",
      method: "POST",
      params,
    },
    {
      isTransformResponse: false,
    },
  );
  return res;
}

/**
 * @description: 用户修改密码
 */
export function changePassword(params) {
  return http.request({
    url: `system/changePwd`,
    method: "POST",
    params,
  });
}

/**
 * @description: 用户登出
 */
export function logout() {
  return http.request({
    url: "auth/logout",
    method: "POST",
  });
}
