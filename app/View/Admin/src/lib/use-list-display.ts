import { useState } from "react";

export type ListDensity = "comfortable" | "compact";
export type ListView = "table" | "cards";

/** 每个页面独立的展示状态，不进入查询参数，也不持久化。 */
export function useListDisplay(defaultView: ListView = "table") {
  const [view, setView] = useState<ListView>(defaultView);
  const [density, setDensity] = useState<ListDensity>("comfortable");
  const [hiddenColumns, setHiddenColumns] = useState<Set<string>>(new Set());

  const setColumnVisible = (key: string, visible: boolean) => {
    setHiddenColumns((previous) => {
      const next = new Set(previous);
      if (visible) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  return {
    view,
    setView,
    density,
    setDensity,
    hiddenColumns,
    setColumnVisible,
    resetColumns: () => setHiddenColumns(new Set()),
  };
}

export type ListDisplayState = ReturnType<typeof useListDisplay>;

/** 保留主标识与操作列，避免隐藏全部字段后出现空卡片或无法操作的列表。 */
export function visibleListColumns<T extends { key: string }>(columns: T[], hiddenColumns: Set<string>): T[] {
  return columns.filter((column, index) => index === 0 || column.key === "actions" || !hiddenColumns.has(column.key));
}
