import { http } from "@/lib/http";

/** GET /api/auth/profile 返回：管理员全字段（去密码）+ roles 关联 */
export interface ProfileRow {
  id: number;
  username: string;
  admin_code: string;
  name: string | null;
  email: string | null;
  phone: string | null;
  status: 0 | 1;
  is_admin: 0 | 1;
  last_login_time: string | null;
  last_login_ip: string | null;
  create_time: string | null;
  roles: Array<{ id: number; role_code: string; role_name: string }>;
}

/** 当前登录用户信息 */
export function getProfile() {
  return http.get<ProfileRow>("/auth/profile");
}

/** 修改密码：后端另有基线校验（不与用户名/旧密码相同、非纯数字） */
export function changePassword(payload: { old_password: string; new_password: string }) {
  return http.post<null>("/auth/change-password", payload);
}

/** 退出登录：后端注销当前会话 */
export function logout() {
  return http.post<null>("/auth/logout");
}