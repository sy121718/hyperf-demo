import { useEffect, useRef } from "react";
import { Link, useParams } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { Badge } from "@rbac/ui/components/ui/badge";
import { Button } from "@rbac/ui/components/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@rbac/ui/components/ui/card";
import { Skeleton } from "@rbac/ui/components/ui/skeleton";
import { getNoticeInfo, markNoticeRead } from "@/api/notice";
import { formatDateTime } from "@/lib/format";
import { noticeTypeLabel } from "@/types/notice";

export default function NoticeDetailPage() {
  const { id } = useParams();
  const noticeId = Number(id);
  const valid = Number.isInteger(noticeId) && noticeId > 0;
  const queryClient = useQueryClient();
  const markedRef = useRef(false);

  const { data, isLoading, isError } = useQuery({
    queryKey: ["notice", "info", noticeId],
    queryFn: () => getNoticeInfo(noticeId),
    enabled: valid,
  });

  const markRead = useMutation({
    mutationFn: markNoticeRead,
    onSuccess: () => {
      // 已读后顶栏未读数与列表 is_read 都要刷新
      void queryClient.invalidateQueries({ queryKey: ["notice", "unread-count"] });
      void queryClient.invalidateQueries({ queryKey: ["notice", "user-notices"] });
    },
  });

  // 进入详情即标记已读（后端幂等）。详情接口不返回 is_read，无法预判，
  // ref 防 StrictMode 双挂载重复触发。
  useEffect(() => {
    if (!data || markedRef.current) {
      return;
    }
    markedRef.current = true;
    markRead.mutate(data.id);
  }, [data, markRead]);

  if (!valid) {
    return (
      <div className="rounded-lg border bg-background p-8 text-center text-sm text-muted-foreground">
        通知不存在
      </div>
    );
  }

  if (isLoading) {
    return (
      <div className="space-y-3">
        <Skeleton className="h-8 w-2/3" />
        <Skeleton className="h-4 w-1/2" />
        <Skeleton className="h-40 w-full" />
      </div>
    );
  }

  if (isError || !data) {
    return (
      <div className="rounded-lg border bg-background p-8 text-center text-sm text-muted-foreground">
        通知加载失败或不存在
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <Button variant="ghost" size="sm" asChild>
        <Link to="/notice">返回通知列表</Link>
      </Button>

      <Card>
        <CardHeader>
          <div className="flex items-center gap-2">
            {data.is_top === 1 && <Badge variant="secondary">置顶</Badge>}
            <Badge variant="outline">{noticeTypeLabel(data.notice_type)}</Badge>
          </div>
          <CardTitle className="text-lg">{data.title}</CardTitle>
          <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <span>发布时间：{formatDateTime(data.publish_time)}</span>
            {data.expire_time && <span>过期时间：{formatDateTime(data.expire_time)}</span>}
            <span>阅读 {data.read_count} 次</span>
          </div>
        </CardHeader>
        <CardContent>
          {/* 正文为纯文本，保留换行即可，不做 HTML 渲染（也符合 CSP 口径） */}
          <div className="whitespace-pre-wrap text-sm leading-7">
            {data.content ?? "暂无正文"}
          </div>
        </CardContent>
      </Card>
    </div>
  );
}