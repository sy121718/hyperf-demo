import type { ReactNode } from "react";
import { ChevronDown, ChevronRight } from "lucide-react";

import { Button } from "@rbac/ui/components/ui/button";
import { Skeleton } from "@rbac/ui/components/ui/skeleton";
import type { ListDensity } from "@/lib/use-list-display";
import { cn } from "@rbac/ui/lib/utils";

/**
 * 手机端树形列表。
 *
 * 树表在窄屏没法看，这里把每个节点渲染成一张卡片：
 * 有子节点时卡片头部可点开折叠，子节点缩进显示在下方。
 */
export interface TreeMobileNode {
  id: number;
  children?: TreeMobileNode[];
}

export interface TreeMobileListProps<T extends TreeMobileNode> {
  roots: T[];
  title: (node: T) => ReactNode;
  /** 标题右侧徽标，如状态 */
  badge?: (node: T) => ReactNode;
  /** 卡片内的字段行 */
  fields: Array<{ label: string; render: (node: T) => ReactNode }>;
  actions?: (node: T) => ReactNode;
  expandedIds: Set<number>;
  onToggle: (id: number) => void;
  loading?: boolean;
  emptyText?: string;
  depth?: number;
  /** 桌面卡片视图用 grid 多列；手机保持 list 单列 */
  layout?: "list" | "grid";
  density?: ListDensity;
}

export function TreeMobileList<T extends TreeMobileNode>({
  roots,
  title,
  badge,
  fields,
  actions,
  expandedIds,
  onToggle,
  loading = false,
  emptyText = "暂无数据",
  depth = 0,
  layout = "list",
  density = "comfortable",
}: TreeMobileListProps<T>) {
  // 只有顶层用多列；子层留在父卡片内单列缩进，避免层级语义被网格打散。
  const effectiveLayout = depth > 0 ? "list" : layout;
  // 多列由内容区宽度决定，侧栏展开时不至于把卡片挤成一条。
  const layoutClass =
    effectiveLayout === "grid"
      ? "grid items-start gap-3 @2xl:grid-cols-2 @5xl:grid-cols-3"
      : "space-y-2";
  const loadingClass = effectiveLayout === "grid" ? layoutClass : "space-y-3";
  const cardPadding = density === "compact" ? "p-2.5" : "p-3.5";
  const fieldGap = density === "compact" ? "gap-y-1" : "gap-y-1.5";

  if (loading) {
    return (
      <div className={cn(effectiveLayout === "grid" && "@container")}>
        <div className={loadingClass}>
          {Array.from({ length: effectiveLayout === "grid" ? 6 : 4 }, (_, index) => (
            <div key={`skeleton-${index}`} className="space-y-2 rounded-xl border bg-card p-4">
              <Skeleton className="h-5 w-1/2" />
              <Skeleton className="h-4 w-3/4" />
            </div>
          ))}
        </div>
      </div>
    );
  }

  if (roots.length === 0) {
    return (
      <div className="rounded-xl border bg-card p-10 text-center text-sm text-muted-foreground">
        {emptyText}
      </div>
    );
  }

  return (
    <div className={cn(effectiveLayout === "grid" && "@container")}>
      <div className={cn(layoutClass, depth > 0 && "mt-2 border-l pl-3")}>
        {roots.map((node) => {
          const children = (node.children ?? []) as T[];
          const hasChildren = children.length > 0;
          const expanded = expandedIds.has(node.id);

          return (
            <div key={node.id} className="min-w-0 space-y-2">
              <div className={cn("space-y-2 rounded-xl border bg-card shadow-sm", cardPadding)}>
                <div className="flex items-start justify-between gap-2">
                  <div className="flex min-w-0 items-center gap-1">
                    {hasChildren ? (
                      <Button
                        variant="ghost"
                        size="icon-xs"
                        className="-ml-1"
                        title={expanded ? "收起" : "展开"}
                        onClick={() => onToggle(node.id)}
                      >
                        {expanded ? <ChevronDown /> : <ChevronRight />}
                      </Button>
                    ) : (
                      <span className="inline-block size-6" />
                    )}
                    <span className="min-w-0 font-medium">{title(node)}</span>
                  </div>
                  {badge ? <div className="shrink-0">{badge(node)}</div> : null}
                </div>

                <dl className={cn("grid grid-cols-2 gap-x-3 pl-1 text-sm", fieldGap)}>
                  {fields.map((field) => (
                    <div key={field.label} className="min-w-0">
                      <dt className="text-xs text-muted-foreground">{field.label}</dt>
                      <dd className="truncate">{field.render(node)}</dd>
                    </div>
                  ))}
                </dl>

                {actions ? (
                  <div className="flex items-center justify-end gap-1 border-t pt-2">
                    {actions(node)}
                  </div>
                ) : null}
              </div>

              {expanded && hasChildren ? (
                <TreeMobileList
                  roots={children}
                  title={title}
                  badge={badge}
                  fields={fields}
                  actions={actions}
                  expandedIds={expandedIds}
                  onToggle={onToggle}
                  depth={depth + 1}
                  layout={layout}
                  density={density}
                />
              ) : null}
            </div>
          );
        })}
      </div>
    </div>
  );
}
