import type { Switch } from "@/types/api";

/** 公告类型：1 通知 / 2 公告 / 3 警告（与后台表单选项一致） */
const NOTICE_TYPE_LABELS: Record<number, string> = {
  1: "通知",
  2: "公告",
  3: "警告",
};

/** 类型码 -> 中文标签，未知类型兜底为「通知」 */
export function noticeTypeLabel(type: number): string {
  return NOTICE_TYPE_LABELS[type] ?? "通知";
}

/** 公告列表行（NoticeResponse::listFields），is_read 由后端按登录用户标注 */
export interface NoticeRow {
  id: number;
  title: string;
  notice_type: number;
  is_top: Switch;
  is_popup: Switch;
  status: number;
  publish_time: string | null;
  expire_time: string | null;
  read_count: number;
  is_read?: Switch;
  create_time: string | null;
}

/** 公告详情（NoticeResponse::detailFields）：含正文，不含 is_read */
export interface NoticeDetail {
  id: number;
  title: string;
  content: string | null;
  notice_type: number;
  is_top: Switch;
  is_popup: Switch;
  status: number;
  publish_time: string | null;
  expire_time: string | null;
  read_count: number;
  create_time: string | null;
  update_time: string | null;
}