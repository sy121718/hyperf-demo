import type { ReactNode } from "react";

import { Button } from "@rbac/ui/components/ui/button";
import { Skeleton } from "@rbac/ui/components/ui/skeleton";
import { cn } from "@rbac/ui/lib/utils";
import type { ListDensity } from "@/lib/use-list-display";

export interface DataCardListProps<T> {
  items: T[];
  rowKey: (item: T) => string | number;
  loading?: boolean;
  error?: boolean;
  onRetry?: () => void;
  emptyText?: string;
  title: (item: T) => ReactNode;
  badge?: (item: T) => ReactNode;
  fields: Array<{ label: string; render: (item: T) => ReactNode }>;
  actions?: (item: T) => ReactNode;
  layout?: "list" | "grid";
  density?: ListDensity;
}

/** 只负责卡片展示，分页或无限滚动由外层决定，避免切换视图时改变查询行为。 */
export function DataCardList<T>({
  items,
  rowKey,
  loading = false,
  error = false,
  onRetry,
  emptyText = "暂无数据",
  title,
  badge,
  fields,
  actions,
  layout = "list",
  density = "comfortable",
}: DataCardListProps<T>) {
  // 根据内容区宽度排多列，避免侧栏展开时仅按屏幕宽度把卡片挤窄。
  const layoutClass = layout === "grid"
    ? "grid gap-4 @2xl:grid-cols-2 @5xl:grid-cols-3"
    : "grid gap-3";

  if (loading) {
    return (
      <div className="@container">
        <div className={layoutClass}>
          {Array.from({ length: layout === "grid" ? 6 : 4 }, (_, index) => (
            <div key={index} className="space-y-2 rounded-xl border bg-card p-4">
              <Skeleton className="h-5 w-1/2" />
              <Skeleton className="h-4 w-3/4" />
              <Skeleton className="h-4 w-2/3" />
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (error && items.length === 0) {
    return (
      <div role="alert" className="flex flex-col items-center gap-2 rounded-xl border bg-card p-10 text-center text-sm text-muted-foreground">
        <span>加载失败，请重试</span>
        {onRetry ? (
          <Button type="button" variant="outline" size="sm" onClick={onRetry}>重新加载</Button>
        ) : null}
      </div>
    );
  }

  if (items.length === 0) {
    return <div className="rounded-xl border bg-card p-10 text-center text-sm text-muted-foreground">{emptyText}</div>;
  }

  return (
    <div className="@container">
      <div className={layoutClass}>
        {items.map((item) => (
          <article key={rowKey(item)} className={cn("flex min-w-0 flex-col rounded-xl border bg-card shadow-sm", density === "compact" ? "gap-2 p-3" : "gap-3 p-4")}>
            <div className="flex items-start justify-between gap-2">
              <div className="min-w-0 break-words font-medium">{title(item)}</div>
              {badge ? <div className="shrink-0">{badge(item)}</div> : null}
            </div>
            <dl className="grid grid-cols-2 gap-x-3 gap-y-1.5 text-sm">
              {fields.map((field) => (
                <div key={field.label} className="min-w-0">
                  <dt className="text-xs text-muted-foreground">{field.label}</dt>
                  <dd className={cn(layout === "list" ? "truncate" : "break-words")}>{field.render(item)}</dd>
                </div>
              ))}
            </dl>
            {actions ? (
              <div className="mt-auto flex flex-wrap items-center justify-end gap-1 border-t pt-2">{actions(item)}</div>
            ) : null}
          </article>
        ))}
      </div>
    </div>
  );
}
