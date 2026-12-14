import { useQuery } from "@tanstack/react-query";
import {
  FileText,
  KeyRound,
  ListChecks,
  Megaphone,
  MonitorSmartphone,
  RefreshCw,
  ShieldCheck,
  TriangleAlert,
  Users,
  type LucideIcon,
} from "lucide-react";
import { Link } from "react-router-dom";

import { Button } from "@rbac/ui/components/ui/button";
import { Card, CardContent } from "@rbac/ui/components/ui/card";
import { Skeleton } from "@rbac/ui/components/ui/skeleton";
import { cn } from "@rbac/ui/lib/utils";
import { getDashboardOverview } from "@/api/dashboard";
import { PageHeader } from "@/components/shared/page-header";
import { ActivityPanels } from "@/pages/dashboard/activity-panels";
import { useAuthStore } from "@/stores/auth";
import type { DashboardCard, DashboardCardKey } from "@/types/dashboard";

// 图标是展示细节；新指标未配置图标时仍可正常显示。
const CARD_ICONS: Record<DashboardCardKey, LucideIcon> = {
  admin_total: Users,
  role_total: ShieldCheck,
  session_total: MonitorSmartphone,
  notice_unread: Megaphone,
  menu_total: ListChecks,
  permission_total: KeyRound,
  operation_today: FileText,
  login_failed_today: TriangleAlert,
};

const metricGrid = "grid grid-cols-2 gap-3 @lg:grid-cols-4 @min-[64rem]:grid-cols-8";

function StatCard({ card }: { card: DashboardCard }) {
  const Icon = CARD_ICONS[card.key] ?? FileText;
  const alert = card.key === "login_failed_today" && card.value > 0;
  const value = card.value.toLocaleString("zh-CN");

  return (
    <Link
      to={card.path}
      className="group block min-w-0 rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
      aria-label={`${card.title}：${value}，前往详情`}
    >
      <Card size="sm" className="h-full group-hover:bg-muted/50 group-hover:ring-foreground/20 motion-safe:transition-colors">
        <CardContent>
          <p className="text-xs font-medium text-muted-foreground">{card.title}</p>
          <div className="mt-1 flex items-center justify-between gap-1.5">
            <p className="break-all text-2xl leading-tight font-semibold tracking-tight">{value}</p>
            <span className={cn("grid size-7 shrink-0 place-items-center rounded-md bg-muted text-muted-foreground", alert && "bg-destructive/10 text-destructive")}>
              <Icon aria-hidden="true" className="size-4" />
            </span>
          </div>
        </CardContent>
      </Card>
    </Link>
  );
}

export default function DashboardPage() {
  const admin = useAuthStore((state) => state.admin);
  const { data, isLoading, isFetching, isError, refetch } = useQuery({
    queryKey: ["dashboard", "overview"],
    queryFn: getDashboardOverview,
  });

  const cards = data?.cards ?? [];
  const activity = Array.isArray(data?.activity) ? undefined : data?.activity;
  const hasContent = cards.length > 0 || activity?.login_trend !== undefined || activity?.operation_ranking !== undefined;

  return (
    <div className="@container space-y-3">
      <PageHeader
        title="概览"
        description={`欢迎回来${admin?.name ? `，${admin.name}` : ""}。查看当前指标和近 7 日活动。`}
        actions={
          <Button type="button" size="sm" variant="outline" disabled={isFetching} onClick={() => void refetch()}>
            <RefreshCw aria-hidden="true" className={cn(isFetching && "motion-safe:animate-spin")} />
            {isFetching ? "正在刷新" : "刷新"}
          </Button>
        }
      />

      {isError ? (
        <p role="alert" className="rounded-lg border bg-card px-3 py-2 text-sm text-muted-foreground">
          {data ? "刷新失败，当前显示上次加载的数据。" : "概览加载失败，请点击刷新重试。"}
        </p>
      ) : null}

      {isLoading ? (
        <div className={metricGrid} aria-busy="true" aria-label="正在加载概览">
          {Array.from({ length: 8 }, (_, index) => <Skeleton key={index} className="h-[76px] rounded-xl" />)}
        </div>
      ) : hasContent ? (
        <div className="space-y-3" aria-busy={isFetching}>
          {cards.length > 0 ? (
            <section aria-label="关键指标" className={metricGrid}>
              {cards.map((card) => <StatCard key={card.key} card={card} />)}
            </section>
          ) : null}
          {activity ? <ActivityPanels {...activity} /> : null}
        </div>
      ) : !isError ? (
        <p className="rounded-lg border bg-card px-4 py-8 text-center text-sm text-muted-foreground">
          当前账号没有可查看的概览指标，请联系超级管理员分配角色。
        </p>
      ) : null}
    </div>
  );
}
