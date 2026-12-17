import { useEffect, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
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
import { FormField } from "@/components/shared/form-field";
import { SearchableMultiSelect } from "@/components/shared/searchable-multi-select";
import { assignAdminRoles, getAdminInfo } from "@/api/admin";
import { getRoleOptions } from "@/api/role";
import { queryKeys } from "@/lib/query-keys";

export interface AdminRoleDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** 目标管理员主键，弹窗打开后据此拉详情 */
  adminId?: number;
}

/**
 * 给管理员分配角色。
 *
 * 分配接口按 admin_code 提交，而列表行里没有这个字段，所以弹窗自己拉一次详情；
 * 顺带用详情里已有的 roles 回填当前选择，省一次请求。
 */
export function AdminRoleDialog({ open, onOpenChange, adminId }: AdminRoleDialogProps) {
  const queryClient = useQueryClient();
  const [roleCodes, setRoleCodes] = useState<string[]>([]);

  const { data: admin } = useQuery({
    queryKey: queryKeys.admin.detail(adminId ?? 0),
    queryFn: () => getAdminInfo(adminId ?? 0),
    enabled: open && adminId !== undefined,
  });

  const { data: roleOptions } = useQuery({
    queryKey: queryKeys.role.options,
    queryFn: getRoleOptions,
    staleTime: 5 * 60_000,
  });

  // 每次打开都按当前详情回填，避免上一次的选择残留
  useEffect(() => {
    if (!open || !admin) {
      return;
    }
    setRoleCodes(admin.roles.map((role) => role.role_code));
  }, [open, admin]);

  const mutation = useMutation({
    mutationFn: () =>
      assignAdminRoles(
        admin?.admin_code ?? "",
        roleCodes,
      ),
    onSuccess: () => {
      toast.success("角色已更新");
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.all });
      onOpenChange(false);
    },
  });

  const options = (roleOptions ?? [])
    .filter((option) => option.code !== "super_admin")
    .map((option) => ({ value: option.code, label: option.label, hint: option.code }));

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>分配角色</DialogTitle>
          <DialogDescription>
            角色决定该管理员能看到哪些菜单、能调用哪些接口。超级管理员恒有全部权限，不参与分配。
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-3">
          <FormField label="角色" hint="未选任何角色时，该管理员登录后没有可用菜单">
            <SearchableMultiSelect
              options={options}
              value={roleCodes}
              onChange={setRoleCodes}
              placeholder="搜索角色名称或标识"
            />
          </FormField>
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            取消
          </Button>
          <SubmitButton
            type="button"
            pending={mutation.isPending}
            disabled={roleCodes.length === 0}
            onClick={() => mutation.mutate()}
          >
            保存
          </SubmitButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}