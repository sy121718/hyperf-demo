import { Button } from "@rbac/ui/components/ui/button";
import { DataCardList, type DataCardListProps } from "@/components/shared/data-card-list";

export interface MobileCardListProps<T> extends Omit<DataCardListProps<T>, "layout" | "density"> {
  /** 手机端触底加载，桌面网格不使用此哨兵。 */
  sentinelRef?: React.RefObject<HTMLDivElement | null>;
  loadingMore?: boolean;
  hasNextPage?: boolean;
}

/** 手机端在公共卡片展示外增加无限滚动状态，与桌面的分页网格分开。 */
export function MobileCardList<T>({
  sentinelRef,
  loadingMore = false,
  hasNextPage = false,
  ...props
}: MobileCardListProps<T>) {
  return (
    <div className="space-y-3">
      <DataCardList {...props} />
      {!props.loading && props.items.length > 0 ? (
        <>
          <div ref={sentinelRef} className="h-1" />
          {loadingMore ? (
            <p className="py-3 text-center text-sm text-muted-foreground">加载中…</p>
          ) : props.error ? (
            <div role="alert" className="flex flex-col items-center gap-2 py-3 text-sm text-muted-foreground">
              <span>加载失败，已加载的内容仍保留</span>
              {props.onRetry ? (
                <Button type="button" variant="outline" size="sm" onClick={props.onRetry}>重新加载</Button>
              ) : null}
            </div>
          ) : (
            <p className="py-3 text-center text-sm text-muted-foreground">{hasNextPage ? "上滑加载更多" : "已经到底了"}</p>
          )}
        </>
      ) : null}
    </div>
  );
}
