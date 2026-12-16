import { Link } from "react-router-dom";

import { Button } from "@rbac/ui/components/ui/button";
import { getToken } from "@/lib/auth";

export default function HomePage() {
  const loggedIn = getToken() !== null;

  return (
    <div className="flex flex-col items-center gap-6 py-16 text-center">
      <h1 className="text-3xl font-semibold">RBAC 权限管理系统</h1>
      <p className="max-w-md text-muted-foreground">
        通知公告与个人中心：浏览系统通知与公告，管理自己的账户。
      </p>
      <div className="flex gap-3">
        <Button asChild>
          <Link to="/notice">查看通知公告</Link>
        </Button>
        {loggedIn ? (
          <Button variant="outline" asChild>
            <Link to="/profile">个人中心</Link>
          </Button>
        ) : (
          <Button variant="outline" asChild>
            <Link to="/login">登录</Link>
          </Button>
        )}
      </div>
    </div>
  );
}