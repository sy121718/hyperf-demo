import { http } from "@/lib/http";
import type { PageResult } from "@/types/api";
import type {
  FileCategoryPayload,
  FileCategoryRow,
  FileCategorySaved,
} from "@/types/file-category";
import type { ListQuery } from "@/lib/list";

/** 附件分类列表：上传与编辑附件时按分类归档，独立页面维护 */
export function getFileCategoryList(params: ListQuery) {
  return http.get<PageResult<FileCategoryRow>>("/attachment/category/list", { params });
}

export function createFileCategory(payload: FileCategoryPayload) {
  return http.post<FileCategorySaved>("/attachment/category/create", payload);
}

export function updateFileCategory(id: number, payload: FileCategoryPayload) {
  return http.put<FileCategorySaved>(`/attachment/category/update/${id}`, payload);
}

export function deleteFileCategory(id: number) {
  return http.delete<null>(`/attachment/category/delete/${id}`);
}