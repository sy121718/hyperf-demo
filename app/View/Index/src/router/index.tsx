import { BrowserRouter, Route, Routes } from "react-router-dom";

import { RequireLogin } from "@/components/require-login";
import SiteLayout from "@/layouts/site-layout";
import HomePage from "@/pages/home";
import LoginPage from "@/pages/login";
import NotFoundPage from "@/pages/not-found";
import NoticeDetailPage from "@/pages/notice/detail";
import NoticeListPage from "@/pages/notice";
import ProfilePage from "@/pages/profile";

/**
 * 前台全部为静态路由，不依赖后端菜单。
 *
 * 登录页独立于站点布局（无顶栏）；其余页面共用布局，
 * 受保护路由包一层 RequireLogin，未登录跳 /login?redirect=…。
 */
export function AppRouter() {
  return (
    <BrowserRouter>
      <Routes>
        <Route element={<SiteLayout />}>
          <Route path="/" element={<HomePage />} />
          <Route
            path="/notice"
            element={
              <RequireLogin>
                <NoticeListPage />
              </RequireLogin>
            }
          />
          <Route
            path="/notice/:id"
            element={
              <RequireLogin>
                <NoticeDetailPage />
              </RequireLogin>
            }
          />
          <Route
            path="/profile"
            element={
              <RequireLogin>
                <ProfilePage />
              </RequireLogin>
            }
          />
          <Route path="*" element={<NotFoundPage />} />
        </Route>
        <Route path="/login" element={<LoginPage />} />
      </Routes>
    </BrowserRouter>
  );
}