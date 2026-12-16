import { useEffect } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { z } from "zod";
import { toast } from "sonner";

import { Button } from "@rbac/ui/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@rbac/ui/components/ui/dialog";
import { Input } from "@rbac/ui/components/ui/input";
import { Textarea } from "@rbac/ui/components/ui/textarea";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@rbac/ui/components/ui/select";
import { SubmitButton } from "@/components/shared/submit-button";
import { FormField } from "@/components/shared/form-field";
import { SearchableMultiSelect } from "@/components/shared/searchable-multi-select";
import type { MultiSelectOption } from "@/components/shared/searchable-multi-select";
import {
  createDataScope,
  getDataScopeInfo,
  getDataScopeTableOptions,
  updateDataScope,
} from "@/api/data-scope";
import { getAllAdmins } from "@/api/admin";
import { getRoleOptions } from "@/api/role";
import { queryKeys } from "@/lib/query-keys";
import type { DataScopeOperator, DataScopePayload, DataScopeValueSource } from "@/types/data-scope";
import { OPERATOR_LABELS, VALUE_SOURCE_LABELS } from "@/types/data-scope";

/**
 * 静态值输入解析：逗号（半角/全角）或换行分隔，纯数字转 number，其余保持字符串.
 * 数字转 number 是为了与整型列（如 create_by）的取值语义一致。
 */
function parseValues(text: string): (string | number)[] {
  return text
    .split(/[,，\n]/)
    .map((item) => item.trim())
    .filter((item) => item !== "")
    .map((item) => (/^\d+$/.test(item) ? Number(item) : item));
}

const schema = z
  .object({
    rule_name: z.string().min(1, "请输入规则名称").max(50),
    table_name: z.string().min(1, "请选择目标表"),
    field: z.string().min(1, "请选择字段"),
    operator: z.enum(["in", "not_in", "eq", "neq", "gt", "gte", "lt", "lte", "like"]),
    value_source: z.enum(["static", "self", "role_ids"]),
    value_text: z.string(),
    role_ids: z.array(z.string()),
    admin_ids: z.array(z.string()),
    api_pattern: z.string().max(100),
    status: z.union([z.literal(0), z.literal(1)]),
    sort_order: z.number().int().min(0),
    remark: z.string().max(200),
  })
  .superRefine((values, ctx) => {
    // 与后端 DataScopeRuleValidator 同口径：静态规则空值列表当场拦住，
    // 不要等写入后变成「恒假条件、一条数据都看不见」
    if (values.value_source === "static" && parseValues(values.value_text).length === 0) {
      ctx.addIssue({ code: "custom", message: "静态取值规则至少需要一个值", path: ["value_text"] });
    }
  });

type FormValues = z.infer<typeof schema>;

const DEFAULT_VALUES: FormValues = {
  rule_name: "",
  table_name: "",
  field: "",
  operator: "in",
  value_source: "static",
  value_text: "",
  role_ids: [],
  admin_ids: [],
  api_pattern: "",
  status: 1,
  sort_order: 0,
  remark: "",
};

export interface DataScopeFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** 传 id 为编辑，不传为新增 */
  ruleId?: number;
}

export function DataScopeFormDialog({ open, onOpenChange, ruleId }: DataScopeFormDialogProps) {
  const queryClient = useQueryClient();
  const isEdit = ruleId !== undefined;

  // 三份选项数据：受控表与字段、角色、管理员。都用 react-query 缓存，
  // 打开弹窗即后台预取，不阻塞表单渲染
  const { data: tableOptions } = useQuery({
    queryKey: queryKeys.dataScope.tables,
    queryFn: getDataScopeTableOptions,
  });
  const { data: roleOptions } = useQuery({
    queryKey: queryKeys.role.options,
    queryFn: getRoleOptions,
  });
  const { data: adminOptions } = useQuery({
    queryKey: queryKeys.admin.allAdmins,
    queryFn: getAllAdmins,
  });

  const {
    register,
    handleSubmit,
    reset,
    watch,
    setValue,
    formState: { errors },
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: DEFAULT_VALUES,
  });

  useEffect(() => {
    if (!open) {
      return;
    }
    if (!isEdit) {
      reset(DEFAULT_VALUES);
      return;
    }

    let cancelled = false;
    void getDataScopeInfo(ruleId).then((detail) => {
      if (cancelled) {
        return;
      }
      reset({
        rule_name: detail.rule_name,
        table_name: detail.table_name,
        field: detail.field,
        operator: detail.operator as DataScopeOperator,
        value_source: detail.value_source as DataScopeValueSource,
        value_text: (detail.value ?? []).map(String).join(", "),
        role_ids: (detail.role_ids ?? []).map(String),
        admin_ids: (detail.admin_ids ?? []).map(String),
        api_pattern: detail.api_pattern ?? "",
        status: detail.status,
        sort_order: detail.sort_order ?? 0,
        remark: detail.remark ?? "",
      });
    });
    return () => {
      cancelled = true;
    };
  }, [open, isEdit, ruleId, reset]);

  const tableName = watch("table_name");
  const valueSource = watch("value_source");
  const operator = watch("operator");
  const status = watch("status");
  const roleIds = watch("role_ids");
  const adminIds = watch("admin_ids");

  // 字段下拉跟随所选表联动；表变化时清掉已选字段，避免残留旧表的字段
  const selectedTable = tableOptions?.find((option) => option.table_name === tableName);
  const fieldOptions: MultiSelectOption[] = (selectedTable?.fields ?? []).map((field) => ({
    value: field,
    label: field,
  }));

  const roleMultiOptions: MultiSelectOption[] = (roleOptions ?? []).map((role) => ({
    value: String(role.value),
    label: role.label,
    hint: role.code,
  }));
  const adminMultiOptions: MultiSelectOption[] = (adminOptions ?? []).map((admin) => ({
    value: String(admin.id),
    label: admin.name || admin.username,
    hint: admin.username,
  }));

  const mutation = useMutation({
    mutationFn: (values: FormValues) => {
      const payload: DataScopePayload = {
        rule_name: values.rule_name,
        table_name: values.table_name,
        field: values.field,
        operator: values.operator,
        value_source: values.value_source,
        role_ids: values.role_ids.map(Number),
        admin_ids: values.admin_ids.map(Number),
        status: values.status,
        sort_order: values.sort_order,
      };
      if (values.value_source === "static") {
        payload.value = parseValues(values.value_text);
      }
      if (values.api_pattern) {
        payload.api_pattern = values.api_pattern;
      }
      if (values.remark) {
        payload.remark = values.remark;
      }
      return isEdit ? updateDataScope(ruleId, payload) : createDataScope(payload);
    },
    onSuccess: () => {
      toast.success(isEdit ? "规则已更新" : "规则已创建");
      void queryClient.invalidateQueries({ queryKey: queryKeys.dataScope.all });
      onOpenChange(false);
    },
  });

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{isEdit ? "编辑数据范围规则" : "新增数据范围规则"}</DialogTitle>
          <DialogDescription>
            命中的规则会追加到查询条件里，多条规则同时生效（AND 收窄）。超级管理员不受限制。
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-3" onSubmit={handleSubmit((values) => mutation.mutate(values))}>
          <FormField label="规则名称" htmlFor="rule_name" required error={errors.rule_name?.message}>
            <Input id="rule_name" placeholder="如：只看自己创建的通知" {...register("rule_name")} />
          </FormField>

          <div className="grid grid-cols-2 gap-3">
            <FormField label="目标表" htmlFor="table_name" required error={errors.table_name?.message}>
              <Select
                value={tableName || undefined}
                onValueChange={(value) => {
                  setValue("table_name", value);
                  setValue("field", "");
                }}
              >
                <SelectTrigger id="table_name" className="w-full">
                  <SelectValue placeholder="选择表" />
                </SelectTrigger>
                <SelectContent>
                  {(tableOptions ?? []).map((option) => (
                    <SelectItem key={option.table_name} value={option.table_name}>
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>

            <FormField label="字段" htmlFor="field" required error={errors.field?.message}>
              <Select
                value={watch("field") || undefined}
                onValueChange={(value) => setValue("field", value)}
                disabled={!tableName}
              >
                <SelectTrigger id="field" className="w-full">
                  <SelectValue placeholder={tableName ? "选择字段" : "先选目标表"} />
                </SelectTrigger>
                <SelectContent>
                  {fieldOptions.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>
          </div>

          <div className="grid grid-cols-2 gap-3">
            <FormField label="条件" error={errors.operator?.message}>
              <Select
                value={operator}
                onValueChange={(value) => setValue("operator", value as DataScopeOperator)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {Object.entries(OPERATOR_LABELS).map(([value, label]) => (
                    <SelectItem key={value} value={value}>
                      {label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>

            <FormField label="取值来源" error={errors.value_source?.message}>
              <Select
                value={valueSource}
                onValueChange={(value) => setValue("value_source", value as DataScopeValueSource)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {Object.entries(VALUE_SOURCE_LABELS).map(([value, label]) => (
                    <SelectItem key={value} value={value}>
                      {label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>
          </div>

          {valueSource === "static" ? (
            <FormField
              label="静态值"
              htmlFor="value_text"
              required
              hint="多个值用逗号或换行分隔；「包含」条件填关键字即可，通配符由后端补"
              error={errors.value_text?.message}
            >
              <Textarea id="value_text" rows={2} className="font-mono text-xs" {...register("value_text")} />
            </FormField>
          ) : (
            <p className="text-xs text-muted-foreground">
              {valueSource === "self"
                ? "取值 = 当前登录管理员的 ID，即「只看与自己相关的数据」。"
                : "取值 = 当前登录用户所拥有角色的 ID 列表。"}
            </p>
          )}

          <FormField label="适用角色" hint="留空 = 不限角色，对所有非超管生效">
            <SearchableMultiSelect
              options={roleMultiOptions}
              value={roleIds}
              onChange={(next) => setValue("role_ids", next)}
              placeholder="搜索角色"
            />
          </FormField>

          <FormField label="适用管理员" hint="留空 = 不限管理员">
            <SearchableMultiSelect
              options={adminMultiOptions}
              value={adminIds}
              onChange={(next) => setValue("admin_ids", next)}
              placeholder="搜索管理员"
            />
          </FormField>

          <FormField
            label="接口限定"
            htmlFor="api_pattern"
            hint="可选。仅在请求路径匹配时生效，支持 * 通配，如 /api/notice/*；留空 = 全部接口"
            error={errors.api_pattern?.message}
          >
            <Input id="api_pattern" className="font-mono text-xs" {...register("api_pattern")} />
          </FormField>

          <div className="grid grid-cols-2 gap-3">
            <FormField label="状态">
              <Select
                value={String(status)}
                onValueChange={(value) => setValue("status", Number(value) === 1 ? 1 : 0)}
              >
                <SelectTrigger className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="1">启用</SelectItem>
                  <SelectItem value="0">停用</SelectItem>
                </SelectContent>
              </Select>
            </FormField>
            <FormField label="排序">
              <Input type="number" {...register("sort_order", { valueAsNumber: true })} />
            </FormField>
          </div>

          <FormField label="备注" htmlFor="remark" error={errors.remark?.message}>
            <Textarea id="remark" rows={2} {...register("remark")} />
          </FormField>

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              取消
            </Button>
            <SubmitButton type="submit" pending={mutation.isPending}>
              保存
            </SubmitButton>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}