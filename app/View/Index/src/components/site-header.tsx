import { Link, useNavigate } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";

import { Badge } from "@rbac/ui/components/ui/badge";
import { Button } from "@rbac/ui/components/ui/button";
import { logout } from "@/api/account";
import { getUnreadCount } from "@/api/notice";
import { clearToken, getToken } from "@/lib/auth";

/**
 * 前台顶栏：站点名 + 导航 + 登录态。
 *
 * 登录态渲染时直读 localStorage（不做响应式订阅）：
 * 登录/退出都会触发路由跳转，布局随之重新挂载，读到的就是新值。
 */
export function SiteHeader() {
  const loggedIn = getToken() !== null;
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  // 未读角标：详情页标记已读后通过相同 queryKey 失效自动刷新
  const { data: unread } = useQuery({
    queryKey: ["notice", "unread-count"],
    queryFn: getUnreadCount,
    enabled: loggedIn,
  });

  const onLogout = async () => {
    try {
      await logout();
    } catch {
      // 接口失败不阻塞退出：本地登录态照样清掉
    } finally {
      clearToken();
      queryClient.clear();
      toast.success("已退出登录");
      navigate("/login", { replace: true });
    }
  };

  const unreadCount = unread?.count ?? 0;

  return (
    <header className="sticky top-0 z-10 border-b bg-background/95 backdrop-blur">
      <div className="mx-auto flex h-14 w-full max-w-3xl items-center justify-between gap-4 px-4">
        <div className="flex items-center gap-6">
          <Link to="/" className="text-base font-semibold">
            RBAC 系统
          </Link>
          <nav className="flex items-center gap-4 text-sm">
            <Link to="/notice" className="text-muted-foreground hover:text-foreground">
              通知公告
              {unreadCount > 0 && (
                <Badge variant="destructive" className="ml-1.5">
                  {unreadCount > 99 ? "99+" : unreadCount}
                </Badge>
              )}
            </Link>
          </nav>
        </div>

        <div className="flex items-center gap-2">
          {loggedIn ? (
            <>
              <Button variant="ghost" size="sm" asChild>
                <Link to="/profile">个人中心</Link>
              </Button>
              <Button variant="outline" size="sm" onClick={onLogout}>
                退出
              </Button>
            </>
          ) : (
            <Button size="sm" asChild>
              <Link to="/login">登录</Link>
            </Button>
          )}
        </div>
      </div>
    </header>
  );
}