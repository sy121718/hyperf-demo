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
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@rbac/ui/components/ui/select";
import { SubmitButton } from "@/components/shared/submit-button";
import { FormField } from "@/components/shared/form-field";
import { createFileCategory, getFileCategoryList, updateFileCategory } from "@/api/file-category";
import type { FileCategoryRow } from "@/types/file-category";
import { queryKeys } from "@/lib/query-keys";

const schema = z.object({
  category_name: z.string().min(1, "请输入分类名称").max(50),
  category_code: z.string().min(1, "请输入分类编码").max(50),
  parent_id: z.number().int().min(0),
  sort_order: z.number().int().min(0),
  icon: z.string().max(50),
  status: z.union([z.literal(0), z.literal(1)]),
});

type FormValues = z.infer<typeof schema>;

const DEFAULT_VALUES: FormValues = {
  category_name: "",
  category_code: "",
  parent_id: 0,
  sort_order: 0,
  icon: "",
  status: 1,
};

export interface FileCategoryFormDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** 传入则为编辑，省略则为新增 */
  row?: FileCategoryRow;
}

/**
 * 文件分类新增/编辑弹窗。
 *
 * 上级分类候选在弹窗内单独拉一次（limit 100），不复用列表页数据——
 * 列表页可能带着筛选条件，候选会缺行。
 */
export function FileCategoryFormDialog({ open, onOpenChange, row }: FileCategoryFormDialogProps) {
  const queryClient = useQueryClient();
  const isEdit = row !== undefined;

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

  const { data: categoryPage } = useQuery({
    queryKey: queryKeys.fileCategory.list({ limit: 100 }),
    queryFn: () => getFileCategoryList({ limit: 100 }),
    enabled: open,
  });

  useEffect(() => {
    if (!open) {
      return;
    }
    reset(
      row
        ? {
            category_name: row.category_name,
            category_code: row.category_code,
            parent_id: row.parent_id,
            sort_order: row.sort_order,
            icon: row.icon ?? "",
            status: row.status,
          }
        : DEFAULT_VALUES,
    );
  }, [open, row, reset]);

  const mutation = useMutation({
    mutationFn: (values: FormValues) =>
      isEdit && row
        ? updateFileCategory(row.id, values)
        : createFileCategory(values),
    onSuccess: () => {
      toast.success(isEdit ? "分类已更新" : "分类已创建");
      void queryClient.invalidateQueries({ queryKey: queryKeys.fileCategory.all });
      onOpenChange(false);
    },
  });

  const status = watch("status");
  const parentId = watch("parent_id");

  // 上级候选：排除自己（自己不能挂自己下），后端还会拦整条子树环
  const parentOptions = (categoryPage?.list ?? []).filter((item) => item.id !== row?.id);

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{isEdit ? "编辑分类" : "新增分类"}</DialogTitle>
          <DialogDescription>
            编码是附件归档用的键，创建后不建议修改；附件挂在该分类下时不能直接删除。
          </DialogDescription>
        </DialogHeader>

        <form className="space-y-3" onSubmit={handleSubmit((values) => mutation.mutate(values))}>
          <FormField
            label="分类名称"
            htmlFor="category_name"
            required
            error={errors.category_name?.message}
          >
            <Input id="category_name" placeholder="如 产品资料" {...register("category_name")} />
          </FormField>
          <FormField
            label="分类编码"
            htmlFor="category_code"
            required
            hint="业务代码按编码取分类，重复会保存失败"
            error={errors.category_code?.message}
          >
            <Input id="category_code" placeholder="如 product" {...register("category_code")} />
          </FormField>
          <div className="grid grid-cols-2 gap-3">
            <FormField label="上级分类" htmlFor="parent_id" error={errors.parent_id?.message}>
              <Select
                value={String(parentId)}
                onValueChange={(value) => setValue("parent_id", Number(value))}
              >
                <SelectTrigger id="parent_id" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="0">无上级</SelectItem>
                  {parentOptions.map((option) => (
                    <SelectItem key={option.id} value={String(option.id)}>
                      {option.category_name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </FormField>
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
                  <SelectItem value="0">禁用</SelectItem>
                </SelectContent>
              </Select>
            </FormField>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <FormField
              label="排序"
              htmlFor="sort_order"
              hint="数字越小越靠前"
              error={errors.sort_order?.message}
            >
              <Input
                id="sort_order"
                type="number"
                min={0}
                {...register("sort_order", { valueAsNumber: true })}
              />
            </FormField>
            <FormField
              label="图标"
              htmlFor="icon"
              hint="lucide 图标名，如 folder"
              error={errors.icon?.message}
            >
              <Input id="icon" placeholder="folder-tree" {...register("icon")} />
            </FormField>
          </div>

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