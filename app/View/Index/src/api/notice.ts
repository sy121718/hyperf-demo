import { http } from "@/lib/http";
import type { PageResult } from "@/types/api";
import type { NoticeDetail, NoticeRow } from "@/types/notice";

/** GET /api/notice/user-notices 的查询参数 */
export interface UserNoticeParams {
  page?: number;
  limit?: number;
  /** 按类型过滤：1 通知 / 2 公告 / 3 警告；不传为全部 */
  notice_type?: number;
}

/** 我的通知列表：仅已发布且未过期，置顶优先，is_read 由后端标注 */
export function getUserNotices(params: UserNoticeParams) {
  return http.get<PageResult<NoticeRow>>("/notice/user-notices", { params });
}

/** 公告详情（含正文）；列表行不含 content，进详情页单独取 */
export function getNoticeInfo(id: number) {
  return http.get<NoticeDetail>(`/notice/info/${id}`);
}

/** 标记已读：后端幂等（唯一键 insertOrIgnore），userId 取登录态，前端不传 */
export function markNoticeRead(noticeId: number) {
  return http.post<null>("/notice/mark-read", { notice_id: noticeId });
}

/** 未读数 = 已发布且本人未读的通知条数 */
export function getUnreadCount() {
  return http.get<{ count: number }>("/notice/unread-count");
}