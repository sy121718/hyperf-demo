import { useState } from "react";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { KeyRound, Pencil, Plus, ShieldOff, ShieldCheck, Trash2, UserCog } from "lucide-react";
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
import { ConfirmDialog } from "@/components/shared/confirm-dialog";
import { StatusBadge } from "@/components/shared/status-badge";
import { RowActions } from "@/components/shared/row-actions";
import type { DataTableColumn } from "@/components/shared/data-table";
import { ResponsiveDataList } from "@/components/shared/responsive-data-list";
import { ListToolbar } from "@/components/shared/list-toolbar";
import { ListDisplayControls } from "@/components/shared/list-display-controls";
import { AdminFormDialog } from "@/pages/system/admin/admin-form-dialog";
import { AdminRoleDialog } from "@/pages/system/admin/admin-role-dialog";
import { ResetPasswordDialog } from "@/pages/system/admin/reset-password-dialog";
import { banAdmin, deleteAdmin, getAdminList, unbanAdmin } from "@/api/admin";
import { formatDateTime } from "@/lib/format";
import { useListState } from "@/lib/list";
import { queryKeys } from "@/lib/query-keys";
import { usePermission } from "@/lib/permission";
import { useResponsiveList } from "@/lib/use-responsive-list";
import type { AdminRow } from "@/types/admin";

export default function AdminPage() {
  const queryClient = useQueryClient();
  const listState = useListState();
  const [formOpen, setFormOpen] = useState(false);
  const [editingId, setEditingId] = useState<number | undefined>(undefined);
  const [resetTarget, setResetTarget] = useState<AdminRow | null>(null);
  const [roleTarget, setRoleTarget] = useState<AdminRow | null>(null);

  const canCreate = usePermission("admin:create");
  const canUpdate = usePermission("admin:update");
  const canDelete = usePermission("admin:delete");
  const canReset = usePermission("admin:resetPassword");
  const canBan = usePermission("admin:ban");
  const canAssignRoles = usePermission("admin:assignRoles");

  // 桌面端服务端分页、手机端无限滚动，同一份筛选参数
  const { items, total, loading, error, onRetry, refreshing, loadingMore, hasNextPage, sentinelRef, isMobile, display } =
    useResponsiveList<AdminRow>({
      queryKey: queryKeys.admin.all,
      fetcher: getAdminList,
      params: listState.params,
      page: listState.page,
      limit: listState.limit,
    });

  const invalidate = () =>
    void queryClient.invalidateQueries({ queryKey: queryKeys.admin.all });

  const deleteMutation = useMutation({
    mutationFn: deleteAdmin,
    onSuccess: () => {
      toast.success("管理员已删除");
      invalidate();
    },
  });

  const banMutation = useMutation({
    mutationFn: (row: AdminRow) => (row.status === 1 ? banAdmin(row.id) : unbanAdmin(row.id)),
    onSuccess: () => {
      toast.success("状态已更新");
      invalidate();
    },
  });

  /** 行操作在表格与卡片里共用 */
  const renderActions = (row: AdminRow) => (
    <RowActions>
      {canUpdate ? (
        <Button
          variant="ghost"
          size="sm"
          onClick={() => {
            setEditingId(row.id);
            setFormOpen(true);
          }}
        >
          <Pencil />
          编辑
        </Button>
      ) : null}
      {canReset ? (
        <Button
          variant="ghost"
          size="icon-sm"
          title="重置密码"
          onClick={() => setResetTarget(row)}
        >
          <KeyRound />
        </Button>
      ) : null}
      {canAssignRoles && row.is_admin !== 1 ? (
        <Button
          variant="ghost"
          size="icon-sm"
          title="分配角色"
          onClick={() => setRoleTarget(row)}
        >
          <UserCog />
        </Button>
      ) : null}
      {canBan && row.is_admin !== 1 ? (
        <ConfirmDialog
          title={row.status === 1 ? "封禁管理员" : "解封管理员"}
          description={
            row.status === 1
              ? `封禁后「${row.username}」将无法登录。`
              : `解封后「${row.username}」可以重新登录。`
          }
          destructive={row.status === 1}
          confirmText={row.status === 1 ? "封禁" : "解封"}
          onConfirm={() => banMutation.mutateAsync(row).then(() => undefined)}
          trigger={
            <Button variant="ghost" size="icon-sm" title={row.status === 1 ? "封禁" : "解封"}>
              {row.status === 1 ? <ShieldOff /> : <ShieldCheck />}
            </Button>
          }
        />
      ) : null}
      {canDelete && row.is_admin !== 1 ? (
        <ConfirmDialog
          title="删除管理员"
          description={`确定删除「${row.username}」吗？该操作会同时清理其角色关联与登录会话。`}
          destructive
          onConfirm={() => deleteMutation.mutateAsync(row.id).then(() => undefined)}
          trigger={
            <Button variant="ghost" size="icon-sm" title="删除">
              <Trash2 className="text-destructive" />
            </Button>
          }
        />
      ) : null}
    </RowActions>
  );

  const columns: DataTableColumn<AdminRow>[] = [
    {
      key: "username",
      header: "用户名",
      mobile: "title",
      cell: (row) => <span className="font-semibold">{row.username}</span>,
    },
    { key: "name", header: "姓名", cell: (row) => row.name || "-" },
    {
      key: "is_admin",
      header: "类型",
      cell: (row) =>
        row.is_admin === 1 ? <Badge>超级管理员</Badge> : <Badge variant="outline">普通管理员</Badge>,
    },
    {
      key: "status",
      header: "状态",
      mobile: "badge",
      cell: (row) => <StatusBadge status={row.status} />,
    },
    { key: "email", header: "邮箱", cell: (row) => row.email || "-" },
    { key: "phone", header: "手机号", cell: (row) => row.phone || "-" },
    {
      key: "last_login_time",
      header: "最后登录",
      mobileLabel: "最后登录 / IP",
      cell: (row) => (
        <div className="space-y-0.5">
          <div>{formatDateTime(row.last_login_time)}</div>
          <div className="text-xs text-muted-foreground">{row.last_login_ip || "-"}</div>
        </div>
      ),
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
        setEditingId(undefined);
        setFormOpen(true);
      }}
    >
      <Plus />
      新增管理员
    </Button>
  ) : null;

  const hasStatusFilter = listState.filters.status !== undefined;
  const hasActiveFilters = hasStatusFilter || listState.search.trim().length > 0;

  return (
    <div className="space-y-5">
      <header className="space-y-1.5">
        <h1 className="text-2xl font-semibold tracking-tight md:text-3xl">管理员</h1>
        <p className="text-sm text-muted-foreground">超级管理员只能通过初始化脚本创建，不能在此新增或删除。</p>
      </header>

      {/* 桌面将筛选、操作与结果收进同一工作区；内容不裁切，操作栏仍沿主滚动区吸顶。 */}
      <section aria-label="管理员列表" className="space-y-3 md:rounded-2xl md:border md:bg-card md:px-6 md:py-4 md:shadow-sm lg:px-8">
        <ListToolbar
          search={listState.search}
          onSearchChange={listState.setSearch}
          searchPlaceholder="搜索账号、姓名或联系方式"
          createButton={createButton}
          filters={statusFilter}
          onReset={listState.reset}
          hasActiveFilters={hasStatusFilter}
          summary={
            <span role="status" className="tabular-nums">
              {refreshing || loading ? "正在加载…" : error ? null : `${hasActiveFilters ? "筛选结果：" : "共 "}${total} 人`}
            </span>
          }
          displayControls={<ListDisplayControls columns={columns} display={display} />}
        />

        {/* 首次呈现和切换视图时淡入；筛选、分页不重播，尊重系统减少动态效果设置。 */}
        <div key={isMobile ? "mobile" : display.view} className="space-y-3 motion-safe:md:animate-in motion-safe:md:fade-in motion-safe:md:duration-150">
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
            emptyText={hasActiveFilters ? "没有匹配的管理员，可调整筛选条件或重置后重试。" : "还没有管理员"}
            page={listState.page}
            limit={listState.limit}
            onPageChange={listState.setPage}
            onLimitChange={listState.setLimit}
          />
        </div>
      </section>

      <AdminFormDialog open={formOpen} onOpenChange={setFormOpen} adminId={editingId} />

      {roleTarget ? (
        <AdminRoleDialog
          open={roleTarget !== null}
          onOpenChange={(open) => {
            if (!open) {
              setRoleTarget(null);
            }
          }}
          adminId={roleTarget.id}
        />
      ) : null}

      {resetTarget ? (
        <ResetPasswordDialog
          open={resetTarget !== null}
          onOpenChange={(open) => {
            if (!open) {
              setResetTarget(null);
            }
          }}
          adminId={resetTarget.id}
          username={resetTarget.username}
        />
      ) : null}
    </div>
  );
}
