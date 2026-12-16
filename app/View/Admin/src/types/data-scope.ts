import type { Switch } from "@/types/api";

/** 数据范围规则行（DataScopeResponse::listFields） */
export interface DataScopeRow {
  id: number;
  rule_name: string;
  table_name: string;
  field: string;
  operator: string;
  value_source: string;
  api_pattern: string | null;
  status: Switch;
  create_time: string | null;
}

/** GET /api/data-scope/info/{id} 的返回 */
export interface DataScopeDetail extends DataScopeRow {
  /** 静态取值列表，value_source=static 时才有意义 */
  value: (string | number)[] | null;
  role_ids: number[] | null;
  admin_ids: number[] | null;
  sort_order: number | null;
  remark: string | null;
  update_time: string | null;
}

export interface DataScopeSaved {
  id: number;
  rule_name: string;
}

/** GET /api/data-scope/tables 的返回（规则表单的表/字段联动选项） */
export interface DataScopeTableOption {
  table_name: string;
  label: string;
  fields: string[];
}

export type DataScopeOperator =
  | "in"
  | "not_in"
  | "eq"
  | "neq"
  | "gt"
  | "gte"
  | "lt"
  | "lte"
  | "like";

export type DataScopeValueSource = "static" | "self" | "role_ids";

export interface DataScopePayload {
  rule_name?: string;
  table_name?: string;
  field?: string;
  operator?: DataScopeOperator;
  value_source?: DataScopeValueSource;
  value?: (string | number)[];
  role_ids?: number[];
  admin_ids?: number[];
  api_pattern?: string;
  status?: Switch;
  sort_order?: number;
  remark?: string;
}

/** 操作符的中文文案与说明，列表与表单共用 */
export const OPERATOR_LABELS: Record<DataScopeOperator, string> = {
  in: "属于",
  not_in: "不属于",
  eq: "等于",
  neq: "不等于",
  gt: "大于",
  gte: "大于等于",
  lt: "小于",
  lte: "小于等于",
  like: "包含",
};

/** 取值来源的中文文案 */
export const VALUE_SOURCE_LABELS: Record<DataScopeValueSource, string> = {
  static: "静态值",
  self: "当前管理员",
  role_ids: "当前用户角色",
};