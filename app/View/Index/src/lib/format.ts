/**
 * 格式化工具。
 *
 * 后端时间统一按 UTC 写入、形如 `2026-11-11 05:53:43.389`，
 * 这里集中做一次解析与本地时区转换，组件里不再各自 new Date。
 * 与 Admin 侧 lib/format.ts 同源，保持前后台展示一致。
 */

/** 空值占位，列表里统一显示这个而不是空白 */
export const EMPTY_TEXT = "-";

/**
 * 解析后端时间串。
 *
 * 后端给的是不带时区的 UTC 字符串，直接 `new Date("2026-11-11 05:53:43.389")`
 * 各浏览器解析不一致（Safari 直接 NaN），所以手动拆分字段再按 UTC 构造。
 */
function parseServerTime(value: string): Date | null {
  const matched = value
    .trim()
    .match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})(?:\.(\d{1,3}))?$/);
  if (!matched) {
    return null;
  }

  const [, year, month, day, hour, minute, second, ms] = matched;
  return new Date(
    Date.UTC(
      Number(year),
      Number(month) - 1,
      Number(day),
      Number(hour),
      Number(minute),
      Number(second),
      Number(ms ?? 0),
    ),
  );
}

function pad(value: number): string {
  return String(value).padStart(2, "0");
}

/** 时间串 -> 本地时区 `YYYY-MM-DD HH:mm:ss`，无法解析时原样返回 */
export function formatDateTime(value: string | null | undefined): string {
  if (!value) {
    return EMPTY_TEXT;
  }

  const date = parseServerTime(value);
  if (!date) {
    return value;
  }

  return (
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ` +
    `${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`
  );
}