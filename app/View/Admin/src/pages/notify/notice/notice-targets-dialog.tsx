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
import { getNoticeTargets, setNoticeTargets } from "@/api/notice";
import { getAllAdmins } from "@/api/admin";
import { queryKeys } from "@/lib/query-keys";

export interface NoticeTargetsDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  noticeId: number | null;
  /** 弹窗标题里带公告名，避免多行操作时不知道在改哪条 */
  noticeTitle?: string;
}

/**
 * 通知目标人群弹窗。
 *
 * 目标只有「全体」与「指定用户」两档（与后端 target_type 1/4 对应）；
 * 打开时先拉当前目标回显，候选管理员单独拉全量，不复用列表页数据。
 */
export function NoticeTargetsDialog({ open, onOpenChange, noticeId, noticeTitle }: NoticeTargetsDialogProps) {
  const queryClient = useQueryClient();
  // "all" = 全体用户；"users" = 指定用户
  const [mode, setMode] = useState<"all" | "users">("all");
  const [userIds, setUserIds] = useState<string[]>([]);

  const { data: targets } = useQuery({
    queryKey: queryKeys.notice.targets(noticeId ?? 0),
    queryFn: () => getNoticeTargets(noticeId ?? 0),
    enabled: open && noticeId !== null,
  });

  const { data: admins } = useQuery({
    queryKey: ["admin", "all"],
    queryFn: getAllAdmins,
    enabled: open,
  });

  // 回显：打开或目标变化时同步本地状态
  useEffect(() => {
    if (!open || targets === undefined) {
      return;
    }
    if (targets.target_type === 4) {
      setMode("users");
      setUserIds(targets.target_ids.map(String));
    } else {
      setMode("all");
      setUserIds([]);
    }
  }, [open, targets]);

  const mutation = useMutation({
    mutationFn: () =>
      setNoticeTargets(
        noticeId ?? 0,
        mode === "all" ? 1 : 4,
        mode === "all" ? undefined : userIds.map(Number),
      ),
    onSuccess: () => {
      toast.success("目标人群已更新");
      void queryClient.invalidateQueries({ queryKey: queryKeys.notice.all });
      onOpenChange(false);
    },
  });

  const adminOptions = (admins ?? []).map((admin) => ({
    value: String(admin.id),
    label: admin.name || admin.username,
    hint: admin.username,
  }));

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>目标人群</DialogTitle>
          <DialogDescription>
            {noticeTitle ? `「${noticeTitle}」` : ""}发布后对哪些用户可见。当前用户视图会展示全部已发布公告，目标人群用于标记推送范围。
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-3">
          <FormField label="人群范围">
            <Select value={mode} onValueChange={(value) => setMode(value === "users" ? "users" : "all")}>
              <SelectTrigger className="w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="all">全体用户</SelectItem>
                <SelectItem value="users">指定用户</SelectItem>
              </SelectContent>
            </Select>
          </FormField>

          {mode === "users" ? (
            <FormField
              label="指定用户"
              hint="至少选择一名用户；想改回全员，把人群范围切回「全体用户」"
            >
              <SearchableMultiSelect
                options={adminOptions}
                value={userIds}
                onChange={setUserIds}
                placeholder="搜索管理员姓名或账号"
              />
            </FormField>
          ) : null}
        </div>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            取消
          </Button>
          <SubmitButton
            type="button"
            pending={mutation.isPending}
            disabled={mode === "users" && userIds.length === 0}
            onClick={() => mutation.mutate()}
          >
            保存
          </SubmitButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}