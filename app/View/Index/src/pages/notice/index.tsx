import { useState } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";

import { Badge } from "@rbac/ui/components/ui/badge";
import { Button } from "@rbac/ui/components/ui/button";
import { Skeleton } from "@rbac/ui/components/ui/skeleton";
import { getUserNotices } from "@/api/notice";
import { formatDateTime } from "@/lib/format";
import { noticeTypeLabel } from "@/types/notice";

const PAGE_SIZE = 10;

/** 类型筛选项；value 为 undefined 表示全部 */
const TYPE_FILTERS: Array<{ label: string; value: number | undefined }> = [
  { label: "全部", value: undefined },
  { label: "通知", value: 1 },
  { label: "公告", value: 2 },
  { label: "警告", value: 3 },
];

export default function NoticeListPage() {
  const [page, setPage] = useState(1);
  const [noticeType, setNoticeType] = useState<number | undefined>(undefined);

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ["notice", "user-notices", { page, noticeType }],
    queryFn: () => getUserNotices({ page, limit: PAGE_SIZE, notice_type: noticeType }),
  });

  const list = data?.list ?? [];
  const total = data?.total ?? 0;
  const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-semibold">通知公告</h1>
        <div className="flex gap-1.5">
          {TYPE_FILTERS.map((item) => (
            <Button
              key={item.label}
              size="sm"
              variant={noticeType === item.value ? "default" : "outline"}
              onClick={() => {
                setNoticeType(item.value);
                setPage(1);
              }}
            >
              {item.label}
            </Button>
          ))}
        </div>
      </div>

      {isLoading && (
        <div className="space-y-2">
          {Array.from({ length: 4 }, (_, i) => (
            <Skeleton key={i} className="h-20 w-full" />
          ))}
        </div>
      )}

      {isError && !isLoading && (
        <div className="flex items-center justify-center gap-3 rounded-lg border bg-background p-8 text-sm text-muted-foreground">
          加载失败
          <Button size="sm" variant="outline" onClick={() => void refetch()}>
            重试
          </Button>
        </div>
      )}

      {!isLoading && !isError && list.length === 0 && (
        <div className="rounded-lg border bg-background p-8 text-center text-sm text-muted-foreground">
          暂无通知
        </div>
      )}

      {!isLoading && !isError && list.length > 0 && (
        <ul className="space-y-2">
          {list.map((notice) => {
            const unread = notice.is_read === 0;
            return (
              <li key={notice.id}>
                <Link
                  to={`/notice/${notice.id}`}
                  className="block rounded-lg border bg-background p-4 transition-colors hover:border-primary/40"
                >
                  <div className="flex items-center gap-2">
                    {unread && (
                      <span
                        className="size-2 shrink-0 rounded-full bg-destructive"
                        aria-label="未读"
                      />
                    )}
                    {notice.is_top === 1 && (
                      <Badge variant="secondary">置顶</Badge>
                    )}
                    <Badge variant="outline">{noticeTypeLabel(notice.notice_type)}</Badge>
                    <span
                      className={
                        unread
                          ? "flex-1 truncate font-medium"
                          : "flex-1 truncate text-muted-foreground"
                      }
                    >
                      {notice.title}
                    </span>
                    <span className="shrink-0 text-xs text-muted-foreground">
                      {formatDateTime(notice.publish_time ?? notice.create_time)}
                    </span>
                  </div>
                </Link>
              </li>
            );
          })}
        </ul>
      )}

      {totalPages > 1 && (
        <div className="flex items-center justify-center gap-3 text-sm">
          <Button
            size="sm"
            variant="outline"
            disabled={page <= 1}
            onClick={() => setPage((p) => p - 1)}
          >
            上一页
          </Button>
          <span className="text-muted-foreground">
            第 {page} / {totalPages} 页
          </span>
          <Button
            size="sm"
            variant="outline"
            disabled={page >= totalPages}
            onClick={() => setPage((p) => p + 1)}
          >
            下一页
          </Button>
        </div>
      )}
    </div>
  );
}