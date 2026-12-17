import type { Switch } from "@/types/api";

/** 文件分类行（FileCategoryResponse::listFields） */
export interface FileCategoryRow {
  id: number;
  category_name: string;
  category_code: string;
  parent_id: number;
  sort_order: number;
  icon: string | null;
  status: Switch;
  create_time: string | null;
}

/** 文件分类写操作入参 */
export interface FileCategoryPayload {
  category_name?: string;
  category_code?: string;
  parent_id?: number;
  sort_order?: number;
  icon?: string;
  status?: Switch;
}

/** 文件分类写操作回执（FileCategoryResponse::saved 白名单） */
export interface FileCategorySaved {
  id: number;
  category_code: string;
}