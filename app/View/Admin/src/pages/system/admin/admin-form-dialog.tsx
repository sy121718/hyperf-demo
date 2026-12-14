import { useEffect, useState } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { skipToken, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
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
import { SubmitButton } from "@/components/shared/submit-button";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { createAdmin, getAdminInfo, updateAdmin } from "@/api/admin";
import { getRoleOptions } from "@/api/role";
import { ApiError } from "@/lib/http";
import { queryKeys } from "@/lib/query-keys";
import { AdminFormFields } from "./admin-form-fields";
import { ADMIN_FORM_DEFAULTS, adminFormSchema, type AdminFormValues } from "./admin-form-schema";

export interface AdminFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  adminId?: number;
}

/** 普通管理员编辑入口；超管身份只由初始化脚本维护。 */
export function AdminFormDialog({ open, onOpenChange, adminId }: AdminFormDialogProps) {
  const queryClient = useQueryClient();
  const isEdit = adminId !== undefined;
  const [discardOpen, setDiscardOpen] = useState(false);
  const rolesQuery = useQuery({
    queryKey: queryKeys.role.options,
    queryFn: getRoleOptions,
    enabled: open,
    staleTime: 5 * 60_000,
  });
  const detailQuery = useQuery({
    queryKey: queryKeys.admin.detail(adminId ?? 0),
    queryFn: adminId === undefined ? skipToken : () => getAdminInfo(adminId),
    enabled: open && isEdit,
    // 编辑时先取最新资料，且不因聚焦或网络重连重置正在输入的内容。
    staleTime: 0,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  });
  const form = useForm<AdminFormValues>({
    resolver: zodResolver(adminFormSchema),
    defaultValues: ADMIN_FORM_DEFAULTS,
  });
  const { reset } = form;
  // 在渲染时订阅，否则只在关闭回调里读取会漏掉脏状态更新。
  const { isDirty } = form.formState;
  const detailReady = !isEdit || (detailQuery.isSuccess && !detailQuery.isFetching);

  useEffect(() => {
    if (!open) {
      setDiscardOpen(false);
      return;
    }
    if (!isEdit) {
      reset(ADMIN_FORM_DEFAULTS);
    } else if (detailQuery.data && !detailQuery.isFetching) {
      const detail = detailQuery.data;
      reset({
        username: detail.username,
        password: "",
        name: detail.name ?? "",
        email: detail.email ?? "",
        phone: detail.phone ?? "",
        status: detail.status,
        role_ids: detail.roles.map((role) => role.id),
      });
    }
  }, [open, isEdit, detailQuery.data, detailQuery.isFetching, reset]);

  const mutation = useMutation({
    mutationFn: (values: AdminFormValues) => {
      // 保持原有接口契约：空串不提交，编辑密码留空表示不修改。
      const base = {
        username: values.username,
        name: values.name || undefined,
        email: values.email || undefined,
        phone: values.phone || undefined,
        status: values.status,
        role_ids: values.role_ids,
      };
      return isEdit
        ? updateAdmin(adminId, { ...base, password: values.password || undefined })
        : createAdmin({ ...base, password: values.password });
    },
    onSuccess: () => {
      toast.success(isEdit ? "管理员已更新" : "管理员已创建");
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.all });
      onOpenChange(false);
    },
    onError: (error) => {
      if (error instanceof ApiError && error.code === 422) {
        for (const name of adminFormSchema.keyof().options) {
          const message = error.errors?.[name]?.[0];
          if (message) {
            form.setError(name, { type: "server", message });
          }
        }
      }
    },
  });

  const handleOpenChange = (nextOpen: boolean) => {
    // 所有关闭入口（取消、叉号、遮罩、Esc）共用同一套保护。
    if (mutation.isPending) return;
    if (!nextOpen && isDirty && detailReady) {
      setDiscardOpen(true);
      return;
    }
    onOpenChange(nextOpen);
  };
  const onSubmit = form.handleSubmit((values) => {
    if (mutation.isPending || !detailReady) return;
    if (!isEdit && values.password.length < 6) {
      form.setError("password", { type: "validate", message: "密码至少 6 位" }, { shouldFocus: true });
      return;
    }
    mutation.mutate(values);
  });

  return (
    <>
      <Dialog open={open} onOpenChange={handleOpenChange}>
        <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{isEdit ? "编辑管理员" : "新增管理员"}</DialogTitle>
            <DialogDescription>
              {isEdit ? "密码留空表示不修改。" : "新建的管理员默认为普通管理员。"}
            </DialogDescription>
          </DialogHeader>
          {!detailReady ? (
            detailQuery.isError ? (
              <div role="alert" className="space-y-3 py-4 text-center text-sm text-muted-foreground">
                <p>管理员资料加载失败，请重试后再编辑。</p>
                <Button variant="outline" onClick={() => void detailQuery.refetch()}>重新加载</Button>
              </div>
            ) : <p role="status" className="py-4 text-sm text-muted-foreground">加载管理员资料…</p>
          ) : (
            <form className="space-y-4" noValidate onSubmit={onSubmit} aria-busy={mutation.isPending}>
              {rolesQuery.isError ? (
                <div role="alert" className="text-sm text-muted-foreground">
                  角色选项加载失败，现有分配保持不变。
                  <Button type="button" variant="link" onClick={() => void rolesQuery.refetch()}>重试</Button>
                </div>
              ) : null}
              <fieldset disabled={mutation.isPending} className="min-w-0">
                <AdminFormFields
                  form={form}
                  isEdit={isEdit}
                  roleOptions={rolesQuery.data ?? []}
                  rolesDisabled={!rolesQuery.isSuccess || mutation.isPending}
                />
              </fieldset>
              <DialogFooter>
                <Button type="button" variant="outline" disabled={mutation.isPending} onClick={() => handleOpenChange(false)}>取消</Button>
                <SubmitButton type="submit" pending={mutation.isPending}>保存</SubmitButton>
              </DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>
      <ConfirmDialog
        open={discardOpen}
        onOpenChange={setDiscardOpen}
        title="放弃未保存的修改？"
        description="关闭后，本次填写的内容将不会保存。"
        confirmText="放弃修改"
        cancelText="继续编辑"
        destructive
        onConfirm={() => onOpenChange(false)}
      />
    </>
  );
}
