import { useState } from "react";
import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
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
import { DataScopeFormDialog } from "@/pages/system/data-scope/data-scope-form-dialog";
import {
  deleteDataScope,
  getDataScopeList,
  getDataScopeTableOptions,
} from "@/api/data-scope";
import { formatDateTime } from "@/lib/format";
import { useListState } from "@/lib/list";
import { queryKeys } from "@/lib/query-keys";
import { usePermission } from "@/lib/permission";
import { useResponsiveList } from "@/lib/use-responsive-list";
import { OPERATOR_LABELS, VALUE_SOURCE_LABELS } from "@/types/data-scope";
import type { DataScopeOperator, DataScopeRow, DataScopeValueSource } from "@/types/data-scope";

export default function DataScopePage() {
  const queryClient = useQueryClient();
  const listState = useListState();
  const [formOpen, setFormOpen] = useState(false);
  const [editingId, setEditingId] = useState<number | undefined>(undefined);

  const canCreate = usePermission("data-scope:create");
  const canUpdate = usePermission("data-scope:update");
  const canDelete = usePermission("data-scope:delete");

  // 表选项同时用于列表筛选与表单联动，缓存在共享 key 里
  const { data: tableOptions } = useQuery({
    queryKey: queryKeys.dataScope.tables,
    queryFn: getDataScopeTableOptions,
  });

  const { items, total, loading, error, onRetry, refreshing, loadingMore, hasNextPage, sentinelRef, isMobile, display } =
    useResponsiveList<DataScopeRow>({
      queryKey: queryKeys.dataScope.all,
      fetcher: getDataScopeList,
      params: listState.params,
      page: listState.page,
      limit: listState.limit,
    });

  const removeMutation = useMutation({
    mutationFn: deleteDataScope,
    onSuccess: () => {
      toast.success("规则已删除");
      void queryClient.invalidateQueries({ queryKey: queryKeys.dataScope.all });
    },
  });

  const tableLabel = (tableName: string) =>
    tableOptions?.find((option) => option.table_name === tableName)?.label ?? tableName;

  /** 行操作在表格与卡片里共用 */
  const renderActions = (row: DataScopeRow) => (
    <RowActions>
      {canUpdate ? (
        <Button
          variant="ghost"
          size="icon-sm"
          title="编辑"
          onClick={() => {
            setEditingId(row.id);
            setFormOpen(true);
          }}
        >
          <Pencil />
        </Button>
      ) : null}
      {canDelete ? (
        <ConfirmDialog
          title="删除规则"
          description={`确定删除规则「${row.rule_name}」吗？删除后立即生效。`}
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

  const columns: DataTableColumn<DataScopeRow>[] = [
    { key: "rule_name", header: "规则名称", mobile: "title" },
    {
      key: "table_name",
      header: "目标表",
      mobile: "badge",
      cell: (row) => <Badge variant="outline">{tableLabel(row.table_name)}</Badge>,
    },
    {
      key: "field",
      header: "字段",
      cell: (row) => <code className="text-xs">{row.field}</code>,
    },
    {
      key: "operator",
      header: "条件",
      cell: (row) => OPERATOR_LABELS[row.operator as DataScopeOperator] ?? row.operator,
    },
    {
      key: "value_source",
      header: "取值",
      cell: (row) => VALUE_SOURCE_LABELS[row.value_source as DataScopeValueSource] ?? row.value_source,
    },
    {
      key: "api_pattern",
      header: "接口限定",
      cell: (row) =>
        row.api_pattern ? (
          <code className="line-clamp-1 max-w-48 text-xs text-muted-foreground">{row.api_pattern}</code>
        ) : (
          <span className="text-muted-foreground">全部</span>
        ),
    },
    {
      key: "status",
      header: "状态",
      mobile: "hidden",
      cell: (row) => <StatusBadge status={row.status} />,
    },
    {
      key: "create_time",
      header: "创建时间",
      mobile: "hidden",
      cell: (row) => formatDateTime(row.create_time),
    },
    {
      key: "actions",
      header: "操作",
      align: "right",
      cell: renderActions,
    },
  ];

  const tableFilter = (
    <Select
      value={String(listState.filters.table_name ?? "all")}
      onValueChange={(value) =>
        listState.setFilter("table_name", value === "all" ? undefined : value)
      }
    >
      <SelectTrigger className="w-full sm:w-40">
        <SelectValue placeholder="目标表" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value="all">全部表</SelectItem>
        {(tableOptions ?? []).map((option) => (
          <SelectItem key={option.table_name} value={option.table_name}>
            {option.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );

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
        <SelectItem value="0">停用</SelectItem>
      </SelectContent>
    </Select>
  );

  const createButton = canCreate ? (
    <Button
      onClick={() => {
        setEditingId(undefined);
        setFormOpen(true);
      }}
    >
      <Plus />
      新增规则
    </Button>
  ) : null;

  return (
    <div className="space-y-4">
      <PageHeader
        title="数据范围"
        description="行级权限：限定某些角色或管理员只能看到、修改指定表的哪些行。超级管理员与定时任务不受限制。"
      />

      <ListToolbar
        search={listState.search}
        onSearchChange={listState.setSearch}
        searchPlaceholder="搜索规则名称 / 表名 / 字段"
        createButton={createButton}
        filters={<>{tableFilter}{statusFilter}</>}
        onReset={listState.reset}
        hasActiveFilters={listState.filters.table_name !== undefined || listState.filters.status !== undefined}
        summary={<Badge variant="secondary">共 {total} 条规则</Badge>}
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
        emptyText="还没有数据范围规则，未配置时所有数据对登录用户可见"
        page={listState.page}
        limit={listState.limit}
        onPageChange={listState.setPage}
        onLimitChange={listState.setLimit}
      />

      <DataScopeFormDialog open={formOpen} onOpenChange={setFormOpen} ruleId={editingId} />
    </div>
  );
}