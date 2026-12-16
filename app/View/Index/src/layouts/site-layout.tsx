import { Outlet } from "react-router-dom";

import { SiteHeader } from "@/components/site-header";

/** 前台站点布局：顶栏 + 内容区，所有前台路由（含登录后的页面）共用 */
export default function SiteLayout() {
  return (
    <div className="flex min-h-svh flex-col bg-muted/30">
      <SiteHeader />
      <main className="mx-auto w-full max-w-3xl flex-1 px-4 py-8">
        <Outlet />
      </main>
    </div>
  );
}