import type { ReactNode } from "react";

import { DataTable, type DataTableColumn } from "@/components/shared/data-table";
import { DataTablePagination } from "@/components/shared/data-table-pagination";
import { DataCardList, type DataCardListProps } from "@/components/shared/data-card-list";
import { MobileCardList } from "@/components/shared/mobile-card-list";
import { ListDisplayControls } from "@/components/shared/list-display-controls";
import { useListDisplay, visibleListColumns, type ListDisplayState } from "@/lib/use-list-display";
import { cn } from "@rbac/ui/lib/utils";

/** 一份列定义供表格和卡片共用；展示切换不改变服务端分页方式。 */
export interface ResponsiveDataListProps<T> {
  columns: DataTableColumn<T>[];
  items: T[];
  total: number;
  loading: boolean;
  error?: boolean;
  onRetry?: () => void;
  refreshing?: boolean;
  loadingMore: boolean;
  hasNextPage: boolean;
  sentinelRef: React.RefObject<HTMLDivElement | null>;
  isMobile: boolean;
  rowKey: (row: T) => string | number;
  emptyText?: string;
  page: number;
  limit: number;
  onPageChange: (page: number) => void;
  onLimitChange: (limit: number) => void;
  /** 传入页面展示状态时，显示设置由操作栏承载；否则在列表顶部显示。 */
  display?: ListDisplayState;
  mobileTitle?: (row: T) => ReactNode;
  mobileBadge?: (row: T) => ReactNode;
  mobileActions?: (row: T) => ReactNode;
  mobileMaxFields?: number;
}

function labelOf<T>(column: DataTableColumn<T>): string {
  return column.mobileLabel ?? (typeof column.header === "string" ? column.header : column.key);
}

function renderCell<T>(column: DataTableColumn<T>, row: T): ReactNode {
  return column.cell ? column.cell(row) : String((row as Record<string, unknown>)[column.key] ?? "-");
}

export function ResponsiveDataList<T>({
  columns,
  items,
  total,
  loading,
  error = false,
  onRetry,
  refreshing = false,
  loadingMore,
  hasNextPage,
  sentinelRef,
  isMobile,
  rowKey,
  emptyText,
  page,
  limit,
  onPageChange,
  onLimitChange,
  display,
  mobileTitle,
  mobileBadge,
  mobileActions,
  mobileMaxFields = 6,
}: ResponsiveDataListProps<T>) {
  const localDisplay = useListDisplay();
  const settings = display ?? localDisplay;
  // 手机保留原来的字段规则；桌面隐藏设置同时作用于表格和卡片。
  const visibleColumns = isMobile ? columns : visibleListColumns(columns, settings.hiddenColumns);
  const titleColumn = visibleColumns.find((column) => column.mobile === "title") ?? visibleColumns[0];
  const badgeColumn = visibleColumns.find((column) => column.mobile === "badge");
  const actionColumn = visibleColumns.find((column) => column.key === "actions");
  const fieldColumns = visibleColumns.filter((column) =>
    column !== titleColumn && column !== badgeColumn && column !== actionColumn && (!isMobile || column.mobile !== "hidden"),
  );
  const cardProps: DataCardListProps<T> = {
    items,
    rowKey,
    loading,
    error,
    onRetry,
    emptyText,
    title: (row) => isMobile && mobileTitle ? mobileTitle(row) : titleColumn ? renderCell(titleColumn, row) : rowKey(row),
    badge: isMobile && mobileBadge ? mobileBadge : badgeColumn ? (row) => renderCell(badgeColumn, row) : undefined,
    fields: (isMobile ? fieldColumns.slice(0, mobileMaxFields) : fieldColumns).map((column) => ({
      label: labelOf(column),
      render: (row: T) => renderCell(column, row),
    })),
    actions: isMobile && mobileActions ? mobileActions : actionColumn?.cell,
  };

  if (isMobile) {
    return <MobileCardList {...cardProps} sentinelRef={sentinelRef} loadingMore={loadingMore} hasNextPage={hasNextPage} />;
  }

  return (
    <>
      {!display ? (
        <div className="flex justify-end"><ListDisplayControls columns={columns} display={settings} /></div>
      ) : null}
      <div
        className={cn("transition-opacity duration-200", refreshing && !loading && "pointer-events-none opacity-60")}
        aria-busy={refreshing}
      >
        {settings.view === "cards" ? (
          <DataCardList {...cardProps} items={error ? [] : items} layout="grid" density={settings.density} />
        ) : (
          <DataTable columns={visibleColumns} rows={items} rowKey={rowKey} loading={loading} error={error} onRetry={onRetry} emptyText={emptyText} density={settings.density} />
        )}
      </div>
      <DataTablePagination total={total} page={page} limit={limit} onPageChange={onPageChange} onLimitChange={onLimitChange} />
    </>
  );
}
