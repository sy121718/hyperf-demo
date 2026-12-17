import { useMemo, useState } from "react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@rbac/ui/components/ui/button";
import { Badge } from "@rbac/ui/components/ui/badge";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@rbac/ui/components/ui/select";
import { PageHeader } from "@/components/shared/page-header";
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { StatusBadge } from "@/components/shared/status-badge";
import { RowActions } from "@/components/shared/row-actions";
import type { DataTableColumn } from "@/components/shared/data-table";
import { ResponsiveDataList } from "@/components/shared/responsive-data-list";
import { ListToolbar } from "@/components/shared/list-toolbar";
import { ListDisplayControls } from "@/components/shared/list-display-controls";
import { FileCategoryFormDialog } from "@/pages/system/file-category/file-category-form-dialog";
import { deleteFileCategory, getFileCategoryList } from "@/api/file-category";
import type { FileCategoryRow } from "@/types/file-category";
import { formatDateTime } from "@/lib/format";
import { useListState } from "@/lib/list";
import { queryKeys } from "@/lib/query-keys";
import { usePermission } from "@/lib/permission";
import { useResponsiveList } from "@/lib/use-responsive-list";

export default function FileCategoryPage() {
  const queryClient = useQueryClient();
  const listState = useListState();
  const [formOpen, setFormOpen] = useState(false);
  const [editingRow, setEditingRow] = useState<FileCategoryRow | undefined>(undefined);

  const canCreate = usePermission("attachment:categoryCreate");
  const canUpdate = usePermission("attachment:categoryUpdate");
  const canDelete = usePermission("attachment:categoryDelete");

  const { items, total, loading, error, onRetry, refreshing, loadingMore, hasNextPage, sentinelRef, isMobile, display } =
    useResponsiveList<FileCategoryRow>({
      queryKey: queryKeys.fileCategory.all,
      fetcher: getFileCategoryList,
      params: listState.params,
      page: listState.page,
      limit: listState.limit,
    });

  const removeMutation = useMutation({
    mutationFn: deleteFileCategory,
    onSuccess: () => {
      toast.success("分类已删除");
      void queryClient.invalidateQueries({ queryKey: queryKeys.fileCategory.all });
    },
  });

  // 上级分类名从当前页数据里查；父行不在本页时只能退回落空，
  // 分类总量不大，翻到父行所在页即可看到
  const parentNameById = useMemo(() => {
    const map = new Map<number, string>();
    for (const row of items) {
      map.set(row.id, row.category_name);
    }
    return map;
  }, [items]);

  /** 行操作在表格与卡片里共用 */
  const renderActions = (row: FileCategoryRow) => (
    <RowActions>
      {canUpdate ? (
        <Button
          variant="ghost"
          size="icon-sm"
          title="编辑"
          onClick={() => {
            setEditingRow(row);
            setFormOpen(true);
          }}
        >
          <Pencil />
        </Button>
      ) : null}
      {canDelete ? (
        <ConfirmDialog
          title="删除分类"
          description={`确定删除分类「${row.category_name}」吗？有子分类或附件挂在它下面时删不掉。`}
          destructive
          onConfirm={() => removeMutation.mutateAsync(row.id).then(() => undefined)}
          trigger={
            <Button variant="ghost" size="icon-sm" title="删除">
              <Trash2 className="text-destructive" />
            </Button>
          }
        />
      ) : null}
    </RowActions>
  );

  const columns: DataTableColumn<FileCategoryRow>[] = [
    {
      key: "category_name",
      header: "分类名称",
      mobile: "title",
      cell: (row) => <span className="font-medium">{row.category_name}</span>,
    },
    {
      key: "category_code",
      header: "分类编码",
      cell: (row) => <code className="text-xs text-muted-foreground">{row.category_code}</code>,
    },
    {
      key: "parent_id",
      header: "上级分类",
      cell: (row) =>
        row.parent_id === 0 ? (
          <span className="text-muted-foreground">-</span>
        ) : (
          <span>{parentNameById.get(row.parent_id) ?? `#${row.parent_id}`}</span>
        ),
    },
    {
      key: "sort_order",
      header: "排序",
      align: "right",
      cell: (row) => row.sort_order,
    },
    {
      key: "status",
      header: "状态",
      mobile: "badge",
      cell: (row) => <StatusBadge status={row.status} />,
    },
    {
      key: "create_time",
      header: "创建时间",
      cell: (row) => formatDateTime(row.create_time),
    },
    {
      key: "actions",
      header: "操作",
      align: "right",
      cell: renderActions,
    },
  ];

  const statusFilter = (
    <Select
      value={String(listState.filters.status ?? "all")}
      onValueChange={(value) =>
        listState.setFilter("status", value === "all" ? undefined : Number(value))
      }
    >
      <SelectTrigger className="w-full sm:w-32">
        <SelectValue placeholder="状态" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="all">全部状态</SelectItem>
        <SelectItem value="1">启用</SelectItem>
        <SelectItem value="0">禁用</SelectItem>
      </SelectContent>
    </Select>
  );

  const createButton = canCreate ? (
    <Button
      onClick={() => {
        setEditingRow(undefined);
        setFormOpen(true);
      }}
    >
      <Plus />
      新增分类
    </Button>
  ) : null;

  return (
    <div className="space-y-4">
      <PageHeader
        title="附件分类"
        description="附件按分类归档，上传与编辑附件时可以选择所属分类。"
      />

      <ListToolbar
        search={listState.search}
        onSearchChange={listState.setSearch}
        searchPlaceholder="搜索分类名称 / 编码"
        createButton={createButton}
        filters={statusFilter}
        onReset={listState.reset}
        hasActiveFilters={listState.filters.status !== undefined}
        summary={<Badge variant="secondary">共 {total} 个分类</Badge>}
        displayControls={<ListDisplayControls columns={columns} display={display} />}
      />

      <ResponsiveDataList
        columns={columns}
        items={items}
        total={total}
        loading={loading}
        error={error}
        onRetry={onRetry}
        refreshing={refreshing}
        loadingMore={loadingMore}
        hasNextPage={hasNextPage}
        sentinelRef={sentinelRef}
        isMobile={isMobile}
        display={display}
        rowKey={(row) => row.id}
        emptyText="还没有分类，点上方新增"
        page={listState.page}
        limit={listState.limit}
        onPageChange={listState.setPage}
        onLimitChange={listState.setLimit}
      />

      <FileCategoryFormDialog
        open={formOpen}
        onOpenChange={setFormOpen}
        row={editingRow}
      />
    </div>
  );
}