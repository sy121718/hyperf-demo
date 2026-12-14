import { useState } from "react";
import { Link } from "react-router-dom";

import { Card, CardContent } from "@rbac/ui/components/ui/card";
import { cn } from "@rbac/ui/lib/utils";
import type { DashboardActivity, DashboardLoginDay, DashboardOperationRank } from "@/types/dashboard";

const linkClass = "shrink-0 rounded-sm text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-ring";

function LoginTrend({ days }: { days: DashboardLoginDay[] }) {
  const [hovered, setHovered] = useState<number | null>(null);
  const [focused, setFocused] = useState<number | null>(null);
  const active = hovered ?? focused;
  const selected = active === null ? undefined : days[active];
  const total = days.reduce((sum, day) => sum + day.count, 0);
  const maximum = Math.max(1, ...days.map((day) => day.count));
  const formatDay = (date: string) => date.slice(5).replace("-", "/");
  // 折线坐标与等宽交互区共用比例，保持窄屏下触发位置对齐。
  const points = days.map((day, index) => `${(index + 0.5) / days.length * 700},${100 - day.count / maximum * 100}`);

  return (
    <Card size="sm" className="min-w-0">
      <CardContent>
        <div className="flex items-center justify-between gap-2">
          <h2 className="font-semibold">登录趋势</h2>
          <Link to="/ops/log/login" className={linkClass}>登录日志</Link>
        </div>
        <div className="mt-1 flex flex-wrap items-baseline justify-between gap-x-2 text-xs text-muted-foreground">
          <p>近 7 日共 <strong className="font-semibold text-foreground">{total.toLocaleString("zh-CN")}</strong> 次尝试</p>
          <p className="tabular-nums">{selected ? `${formatDay(selected.date)} · ${selected.count.toLocaleString("zh-CN")} 次` : "按 UTC 统计"}</p>
        </div>
        <div className="mt-4 flex gap-2">
          <div aria-hidden="true" className="flex h-28 shrink-0 flex-col justify-between text-[11px] leading-none text-muted-foreground tabular-nums">
            <span>{maximum.toLocaleString("zh-CN")}</span><span>0</span>
          </div>
          <div className="relative h-28 min-w-0 flex-1">
            <svg viewBox="0 0 700 100" preserveAspectRatio="none" aria-hidden="true" className="absolute inset-0 h-full w-full overflow-visible">
              <path d="M0 0H700 M0 50H700 M0 100H700" className="fill-none stroke-border" vectorEffect="non-scaling-stroke" />
              <polyline points={points.join(" ")} className="fill-none stroke-dashboard-activity" strokeWidth="2" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
            </svg>
            <div className="relative flex h-full" onPointerLeave={() => setHovered(null)}>
              {days.map((day, index) => (
                <button
                  key={day.date}
                  type="button"
                  aria-label={`${day.date}（UTC），${day.count} 次登录尝试`}
                  onPointerEnter={() => setHovered(index)}
                  onFocus={() => setFocused(index)}
                  onBlur={() => setFocused(null)}
                  className="relative min-w-0 flex-1 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                >
                  {selected === day ? <span aria-hidden="true" className="absolute inset-y-0 left-1/2 border-l border-dashboard-activity/40" /> : null}
                  <span
                    aria-hidden="true"
                    className={cn("absolute left-1/2 size-2 -translate-1/2 rounded-full bg-dashboard-activity ring-2 ring-card", selected === day && "size-2.5")}
                    style={{ top: `${100 - day.count / maximum * 100}%` }}
                  />
                </button>
              ))}
            </div>
            <div aria-hidden="true" className="mt-2 flex justify-between text-[11px] text-muted-foreground tabular-nums">
              {days.map((day, index) => (
                <span key={day.date} className={cn("flex-1 text-center", index % 2 !== 0 && "invisible @sm:visible")}>
                  {formatDay(day.date)}
                </span>
              ))}
            </div>
          </div>
        </div>
        <details className="mt-8 text-xs text-muted-foreground">
          <summary className="w-fit cursor-pointer rounded-sm hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring">查看每日数据</summary>
          <table className="mt-2 w-full text-left tabular-nums">
            <thead><tr className="border-b"><th scope="col" className="py-1 font-medium">日期（UTC）</th><th scope="col" className="py-1 text-right font-medium">登录尝试</th></tr></thead>
            <tbody>
              {days.map((day) => (
                <tr key={day.date} className="border-b last:border-0"><td className="py-1">{day.date}</td><td className="py-1 text-right text-foreground">{day.count.toLocaleString("zh-CN")}</td></tr>
              ))}
            </tbody>
          </table>
        </details>
      </CardContent>
    </Card>
  );
}

function OperationRanking({ rows }: { rows: DashboardOperationRank[] }) {
  const maximum = rows[0]?.count ?? 1;

  return (
    <Card size="sm" className="min-w-0">
      <CardContent>
        <div className="flex items-center justify-between gap-2">
          <h2 className="font-semibold">操作排行</h2>
          <Link to="/ops/log/operation" className={linkClass}>操作日志</Link>
        </div>
        <p className="mt-1 text-xs text-muted-foreground">近 7 日按执行次数排名 · 前 5 项（UTC）</p>
        {rows.length === 0 ? (
          <div className="mt-3 grid min-h-28 place-items-center rounded-lg border border-dashed px-3 text-center text-xs text-muted-foreground">这段时间暂无操作记录</div>
        ) : (
          <ol className="mt-2 space-y-0.5">
            {rows.map((row, index) => (
              <li key={row.operation} className="grid grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2 rounded-md px-1 py-1 hover:bg-muted/60">
                <span aria-hidden="true" className="min-w-4 text-xs text-muted-foreground tabular-nums">{index + 1}</span>
                <span className="break-all text-xs font-medium">{row.operation}</span>
                <span className="text-xs tabular-nums">{row.count.toLocaleString("zh-CN")} 次</span>
                <div aria-hidden="true" className="col-start-2 mt-1.5 h-1 rounded-sm bg-muted">
                  <div className="h-full rounded-r-sm bg-dashboard-activity" style={{ width: `${row.count / maximum * 100}%` }} />
                </div>
              </li>
            ))}
          </ol>
        )}
      </CardContent>
    </Card>
  );
}

export function ActivityPanels({ login_trend, operation_ranking }: DashboardActivity) {
  const showTrend = Boolean(login_trend?.length);
  const showRanking = operation_ranking !== undefined;
  if (!showTrend && !showRanking) return null;

  return (
    <section aria-label="近 7 日活动" className={cn("grid gap-3", showTrend && showRanking && "@min-[46rem]:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]")}>
      {showTrend && login_trend ? <LoginTrend days={login_trend} /> : null}
      {showRanking ? <OperationRanking rows={operation_ranking} /> : null}
    </section>
  );
}
