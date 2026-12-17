import { useEffect, useState } from "react";
import { useQuery } from "@tanstack/react-query";

import { Button } from "@rbac/ui/components/ui/button";
import { Input } from "@rbac/ui/components/ui/input";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@rbac/ui/components/ui/dialog";
import { getNoticeStatistics } from "@/api/notice";
import { queryKeys } from "@/lib/query-keys";
import { NOTICE_STATUS_LABELS, NOTICE_TYPE_LABELS } from "@/types/notice";

export interface NoticeStatisticsDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

/** Date -> YYYY-MM-DD，供 <input type="date"> 使用 */
function toDateInputValue(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${date.getFullYear()}-${month}-${day}`;
}

/** 默认统计近 30 天（含今天），与后端缺省口径一致 */
function defaultRange(): { start: string; end: string } {
  const end = new Date();
  const start = new Date();
  start.setDate(start.getDate() - 29);
  return { start: toDateInputValue(start), end: toDateInputValue(end) };
}

/**
 * 公告统计弹窗。
 *
 * 后端 GetStatistics 按 create_time 区间聚合类型/状态分布与阅读总量，
 * 这里只做展示：两个日期输入决定查询区间，缺失或倒挂时不发请求。
 */
export function NoticeStatisticsDialog({ open, onOpenChange }: NoticeStatisticsDialogProps) {
  const [range, setRange] = useState(() => defaultRange());

  // 每次打开都回到默认区间，避免上次查询的区间残留
  useEffect(() => {
    if (open) {
      setRange(defaultRange());
    }
  }, [open]);

  const validRange = range.start !== "" && range.end !== "" && range.start <= range.end;

  const { data, isFetching } = useQuery({
    queryKey: queryKeys.notice.statistics({ start_date: range.start, end_date: range.end }),
    queryFn: () =>
      getNoticeStatistics({ start_date: range.start, end_date: range.end }),
    enabled: open && validRange,
  });

  const statusRows = (data?.status_stats ?? []).map((item) => ({
    label: NOTICE_STATUS_LABELS[item.status] ?? `状态 ${item.status}`,
    count: item.count,
  }));
  const typeRows = (data?.type_stats ?? []).map((item) => ({
    label: NOTICE_TYPE_LABELS[item.notice_type] ?? `类型 ${item.notice_type}`,
    count: item.count,
  }));
  const totalCount = statusRows.reduce((sum, row) => sum + row.count, 0);

  /** 占比条：按当前分组内最大计数归一 */
  const renderBreakdown = (rows: { label: string; count: number }[]) => {
    const max = Math.max(...rows.map((row) => row.count), 1);
    return (
      <div className="space-y-2">
        {rows.map((row) => (
          <div key={row.label} className="space-y-1">
            <div className="flex items-center justify-between text-sm">
              <span>{row.label}</span>
              <span className="text-muted-foreground">{row.count} 条</span>
            </div>
            <div className="h-2 rounded-full bg-muted">
              <div
                className="h-2 rounded-full bg-primary"
                style={{ width: `${Math.round((row.count / max) * 100)}%` }}
              />
            </div>
          </div>
        ))}
      </div>
    );
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>公告统计</DialogTitle>
          <DialogDescription>
            按创建时间统计公告的类型与状态分布、阅读总量。区间缺失或倒挂时不查询。
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <div className="space-y-1">
              <label htmlFor="notice-stat-start" className="text-sm font-medium">
                起始日期
              </label>
              <Input
                id="notice-stat-start"
                type="date"
                value={range.start}
                max={range.end}
                onChange={(event) => setRange((prev) => ({ ...prev, start: event.target.value }))}
              />
            </div>
            <div className="space-y-1">
              <label htmlFor="notice-stat-end" className="text-sm font-medium">
                结束日期
              </label>
              <Input
                id="notice-stat-end"
                type="date"
                value={range.end}
                min={range.start}
                onChange={(event) => setRange((prev) => ({ ...prev, end: event.target.value }))}
              />
            </div>
          </div>

          {!validRange ? (
            <p className="text-sm text-muted-foreground">请选择有效的日期区间（起始不得晚于结束）。</p>
          ) : data === undefined ? (
            <p className="text-sm text-muted-foreground">{isFetching ? "统计中…" : "暂无数据"}</p>
          ) : totalCount === 0 ? (
            <p className="text-sm text-muted-foreground">该时段没有创建公告。</p>
          ) : (
            <>
              <div className="grid grid-cols-2 gap-3">
                <div className="rounded-lg border p-3">
                  <p className="text-sm text-muted-foreground">公告总数</p>
                  <p className="text-2xl font-semibold">{totalCount}</p>
                </div>
                <div className="rounded-lg border p-3">
                  <p className="text-sm text-muted-foreground">阅读总量</p>
                  <p className="text-2xl font-semibold">{data.total_read_count}</p>
                </div>
              </div>

              {statusRows.length > 0 ? (
                <div className="space-y-2">
                  <p className="text-sm font-medium">按状态</p>
                  {renderBreakdown(statusRows)}
                </div>
              ) : null}

              {typeRows.length > 0 ? (
                <div className="space-y-2">
                  <p className="text-sm font-medium">按类型</p>
                  {renderBreakdown(typeRows)}
                </div>
              ) : null}
            </>
          )}
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            关闭
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}