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
import { batchPushNotice, getNoticeTargets } from "@/api/notice";
import { getAllAdmins } from "@/api/admin";
import { queryKeys } from "@/lib/query-keys";

export interface NoticeBatchPushDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  noticeId: number | null;
  /** 弹窗标题里带公告名，避免多行操作时不知道在推哪条 */
  noticeTitle?: string;
}

/**
 * 公告批量推送弹窗（追加语义）。
 *
 * 与「目标人群」弹窗的替换语义互补：这里只把新选的用户追加进目标，
 * 不动已有目标。已在目标里的用户从候选中排除，后端也会再按行去重。
 */
export function NoticeBatchPushDialog({ open, onOpenChange, noticeId, noticeTitle }: NoticeBatchPushDialogProps) {
  const queryClient = useQueryClient();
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

  // 每次打开重置选择；回显数据只用于排除已推送用户，不预填
  useEffect(() => {
    if (open) {
      setUserIds([]);
    }
  }, [open, noticeId]);

  const mutation = useMutation({
    mutationFn: () => batchPushNotice(noticeId ?? 0, userIds.map(Number)),
    onSuccess: (result) => {
      toast.success(`已推送给 ${result.count} 名用户`);
      void queryClient.invalidateQueries({ queryKey: queryKeys.notice.all });
      void queryClient.invalidateQueries({ queryKey: queryKeys.notice.targets(noticeId ?? 0) });
      onOpenChange(false);
    },
  });

  const currentIds = targets?.target_type === 4 ? targets.target_ids.map(String) : [];
  const isAll = targets?.target_type === 1;

  // 已在目标里的用户不再作为候选，避免重复推送
  const adminOptions = (admins ?? [])
    .filter((admin) => !currentIds.includes(String(admin.id)))
    .map((admin) => ({
      value: String(admin.id),
      label: admin.name || admin.username,
      hint: admin.username,
    }));

  const currentLabel = isAll
    ? "全体用户"
    : currentIds.length === 0
      ? "尚未设置"
      : `${currentIds.length} 名指定用户`;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>批量推送</DialogTitle>
          <DialogDescription>
            {noticeTitle ? `「${noticeTitle}」` : ""}当前目标：{currentLabel}。
            {isAll
              ? "当前为全体用户，追加的指定用户会作为额外标记记录，不改变全体口径。"
              : "推送只追加新选用户，已有目标保持不变。"}
          </DialogDescription>
        </DialogHeader>

        <FormField
          label="追加推送用户"
          hint={
            targets === undefined
              ? "正在加载当前目标…"
              : "至少选择一名用户；已在目标中的用户不会出现在候选里"
          }
        >
          <SearchableMultiSelect
            options={adminOptions}
            value={userIds}
            onChange={setUserIds}
            placeholder="搜索管理员姓名或账号"
          />
        </FormField>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            取消
          </Button>
          <SubmitButton
            type="button"
            pending={mutation.isPending}
            disabled={userIds.length === 0}
            onClick={() => mutation.mutate()}
          >
            推送
          </SubmitButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}