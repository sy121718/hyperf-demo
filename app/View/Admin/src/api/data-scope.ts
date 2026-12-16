import { http } from "@/lib/http";
import type { PageResult } from "@/types/api";
import type {
  DataScopeDetail,
  DataScopePayload,
  DataScopeRow,
  DataScopeSaved,
  DataScopeTableOption,
} from "@/types/data-scope";
import type { ListQuery } from "@/lib/list";

export function getDataScopeList(params: ListQuery) {
  return http.get<PageResult<DataScopeRow>>("/data-scope/list", { params });
}

/** 可设限的表与字段选项，供规则表单联动 */
export function getDataScopeTableOptions() {
  return http.get<DataScopeTableOption[]>("/data-scope/tables");
}

export function getDataScopeInfo(id: number) {
  return http.get<DataScopeDetail>(`/data-scope/info/${id}`);
}

export function createDataScope(payload: DataScopePayload) {
  return http.post<DataScopeSaved>("/data-scope/create", payload);
}

export function updateDataScope(id: number, payload: DataScopePayload) {
  return http.put<DataScopeSaved>(`/data-scope/update/${id}`, payload);
}

export function deleteDataScope(id: number) {
  return http.delete<null>(`/data-scope/delete/${id}`);
}