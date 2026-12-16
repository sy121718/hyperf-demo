import type { ReactNode } from "react";
import { Navigate, useLocation } from "react-router-dom";

import { getToken } from "@/lib/auth";

/**
 * 登录守卫：未登录访问受保护路由时跳登录页并携带 redirect。
 *
 * 登录态直接读 localStorage 即可：登录/退出都会触发路由跳转，
 * 路由树重新挂载时读到的就是新值，不需要额外订阅。
 */
export function RequireLogin({ children }: { children: ReactNode }) {
  const location = useLocation();

  if (getToken()) {
    return <>{children}</>;
  }

  const redirect = encodeURIComponent(`${location.pathname}${location.search}`);
  return <Navigate to={`/login?redirect=${redirect}`} replace />;
}