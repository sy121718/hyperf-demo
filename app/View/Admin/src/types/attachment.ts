import type { Switch } from "@/types/api";

/** 附件行（AttachmentResponse::listFields） */
export interface AttachmentRow {
  id: number;
  category_id: number | null;
  file_name: string;
  file_path: string;
  file_size: number;
  file_type: string;
  mime_type: string | null;
  storage_type: string | null;
  url: string | null;
  status: Switch;
  create_time: string | null;
}

export interface AttachmentSaved {
  id: number;
  file_name: string;
  url: string | null;
}

/**
 * 元数据登记请求体（POST /attachment/upload，不传文件流）。
 *
 * 真实文件上传走 uploadAttachmentFile()，见 api/attachment.ts。
 */
export interface AttachmentUploadPayload {
  file_name: string;
  file_path: string;
  file_size: number;
  file_type: string;
  mime_type?: string;
  storage_type?: string;
  storage_path?: string;
  url?: string;
  md5?: string;
  category_id?: number;
  extra_info?: Record<string, unknown>;
}

export interface AttachmentUpdatePayload {
  file_name?: string;
  file_type?: string;
  storage_type?: string;
  status?: Switch;
  category_id?: number;
  mime_type?: string;
  storage_path?: string;
  url?: string;
  extra_info?: Record<string, unknown>;
}
