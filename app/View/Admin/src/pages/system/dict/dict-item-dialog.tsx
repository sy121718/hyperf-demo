import { useEffect } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation, useQueryClient } from "@tanstack/react-query";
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
import { SubmitButton } from "@/components/shared/submit-button";
import { FormField } from "@/components/shared/form-field";
import { createDictItem, updateDictItem } from "@/api/dict";
import type { DictItemOption } from "@/types/dict";
import { queryKeys } from "@/lib/query-keys";

const schema = z.object({
  item_label: z.string().min(1, "请输入显示名称").max(100),
  item_value: z.string().min(1, "请输入值").max(100),
  sort_order: z.number().int().min(0),
});

type FormValues = z.infer<typeof schema>;

const DEFAULT_VALUES: FormValues = {
  item_label: "",
  item_value: "",
  sort_order: 0,
};

export interface DictItemDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** 所属字典，新增时随请求体提交 */
  dictId: number;
  /** 传入则为编辑，省略则为新增 */
  item?: DictItemOption;
}

/**
 * 字典项新增/编辑弹窗。
 *
 * 字典项的候选值就在当前展开的那一行里，直接由调用方传进来即可，
 * 不必像字典主表那样再拉一次详情。
 */
export function DictItemDialog({ open, onOpenChange, dictId, item }: DictItemDialogProps) {
  const queryClient = useQueryClient();
  const isEdit = item !== undefined;

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: DEFAULT_VALUES,
  });

  useEffect(() => {
    if (!open) {
      return;
    }
    reset(
      item
        ? {
            item_label: item.item_label,
            item_value: item.item_value,
            sort_order: item.sort_order,
          }
        : DEFAULT_VALUES,
    );
  }, [open, item, reset]);

  const mutation = useMutation({
    mutationFn: (values: FormValues) =>
      isEdit && item
        ? updateDictItem(item.id, values)
        : createDictItem({ ...values, dict_id: dictId }),
    onSuccess: () => {
      toast.success(isEdit ? "字典项已更新" : "字典项已创建");
      void queryClient.invalidateQueries({ queryKey: queryKeys.dict.all });
      onOpenChange(false);
    },
  });

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{isEdit ? "编辑字典项" : "新增字典项"}</DialogTitle>
          <DialogDescription>
            值是业务代码取用的键，同一字典内不能重复；显示名称只用于界面展示。
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-3" onSubmit={handleSubmit((values) => mutation.mutate(values))}>
          <FormField
            label="显示名称"
            htmlFor="item_label"
            required
            error={errors.item_label?.message}
          >
            <Input id="item_label" placeholder="如 男" {...register("item_label")} />
          </FormField>
          <FormField
            label="值"
            htmlFor="item_value"
            required
            hint="写入业务表的实际取值，保存后尽量不再改动"
            error={errors.item_value?.message}
          >
            <Input id="item_value" placeholder="如 1" {...register("item_value")} />
          </FormField>
          <FormField
            label="排序"
            htmlFor="sort_order"
            hint="数字越小越靠前"
            error={errors.sort_order?.message}
          >
            <Input id="sort_order" type="number" min={0} {...register("sort_order", { valueAsNumber: true })} />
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