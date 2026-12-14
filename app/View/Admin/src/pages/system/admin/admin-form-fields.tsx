import { useId } from "react";
import { Controller, type UseFormReturn } from "react-hook-form";

import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
} from "@rbac/ui/components/ui/field";
import { Input } from "@rbac/ui/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@rbac/ui/components/ui/select";
import { SearchableMultiSelect } from "@/components/shared/searchable-multi-select";
import type { RoleOption } from "@/types/role";
import type { AdminFormValues } from "./admin-form-schema";

interface AdminFormFieldsProps {
  form: UseFormReturn<AdminFormValues>;
  isEdit: boolean;
  roleOptions: RoleOption[];
  rolesDisabled: boolean;
}

/** 官方 Field 负责展示；控件显式关联标签、说明和错误，不隐式注入属性。 */
export function AdminFormFields({ form, isEdit, roleOptions, rolesDisabled }: AdminFormFieldsProps) {
  const id = useId();
  const textFields = [
    { name: "username", label: "用户名", type: "text", required: true, autoComplete: "off" },
    { name: "password", label: isEdit ? "新密码" : "密码", type: "password", required: !isEdit, autoComplete: "new-password" },
    { name: "name", label: "姓名", type: "text", required: false, autoComplete: "name" },
    { name: "email", label: "邮箱", type: "email", required: false, autoComplete: "email" },
    { name: "phone", label: "手机号", type: "tel", required: false, autoComplete: "tel" },
  ] as const;

  return (
    <FieldGroup className="gap-3">
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        {textFields.map((item) => (
          <Controller
            key={item.name}
            name={item.name}
            control={form.control}
            render={({ field, fieldState }) => (
              <Field data-invalid={fieldState.invalid}>
                <FieldLabel htmlFor={`${id}-${item.name}`}>
                  {item.label}
                  {item.required ? <span aria-hidden="true" className="text-destructive">*</span> : null}
                </FieldLabel>
                <Input
                  {...field}
                  id={`${id}-${item.name}`}
                  type={item.type}
                  autoComplete={item.autoComplete}
                  aria-required={item.required}
                  aria-invalid={fieldState.invalid}
                  aria-describedby={fieldState.invalid ? `${id}-${item.name}-error` : undefined}
                  placeholder={item.name === "password" ? (isEdit ? "留空不修改" : "至少 6 位") : undefined}
                />
                <FieldError id={`${id}-${item.name}-error`} errors={[fieldState.error]} />
              </Field>
            )}
          />
        ))}
        <Controller
          name="status"
          control={form.control}
          render={({ field, fieldState }) => (
            <Field data-invalid={fieldState.invalid}>
              <FieldLabel htmlFor={`${id}-status`}>状态</FieldLabel>
              <Select
                name={field.name}
                value={String(field.value)}
                onValueChange={(value) => field.onChange(value === "1" ? 1 : 0)}
              >
                <SelectTrigger
                  ref={field.ref}
                  id={`${id}-status`}
                  className="w-full"
                  onBlur={field.onBlur}
                  aria-invalid={fieldState.invalid}
                  aria-describedby={fieldState.invalid ? `${id}-status-error` : undefined}
                >
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="1">启用</SelectItem>
                  <SelectItem value="0">禁用</SelectItem>
                </SelectContent>
              </Select>
              <FieldError id={`${id}-status-error`} errors={[fieldState.error]} />
            </Field>
          )}
        />
      </div>
      <Controller
        name="role_ids"
        control={form.control}
        render={({ field, fieldState }) => (
          <Field data-invalid={fieldState.invalid}>
            <FieldLabel htmlFor={`${id}-roles`}>角色</FieldLabel>
            <SearchableMultiSelect
              id={`${id}-roles`}
              aria-invalid={fieldState.invalid}
              aria-describedby={`${id}-roles-hint${fieldState.invalid ? ` ${id}-roles-error` : ""}`}
              disabled={rolesDisabled}
              options={roleOptions.map((option) => ({
                value: String(option.value),
                label: option.label,
                hint: option.code,
              }))}
              value={field.value.map(String)}
              onChange={(next) => field.onChange(next.map(Number))}
              placeholder="选择角色"
            />
            <FieldDescription id={`${id}-roles-hint`}>不选则没有任何角色权限</FieldDescription>
            <FieldError id={`${id}-roles-error`} errors={[fieldState.error]} />
          </Field>
        )}
      />
    </FieldGroup>
  );
}
