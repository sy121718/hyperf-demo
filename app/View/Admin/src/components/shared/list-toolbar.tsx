import { useEffect, useId, useState, type ReactNode } from "react";
import { SlidersHorizontal } from "lucide-react";

import { Button } from "@rbac/ui/components/ui/button";
import { Input } from "@rbac/ui/components/ui/input";
import { Label } from "@rbac/ui/components/ui/label";
import {
  Sheet,
  SheetClose,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from "@rbac/ui/components/ui/sheet";
import { ListActionBar } from "@/components/shared/list-action-bar";
import { SearchInput } from "@/components/shared/search-input";
import { useIsMobile } from "@/lib/use-responsive-list";

export interface ListToolbarProps {
  search: string;
  onSearchChange: (value: string) => void;
  searchPlaceholder?: string;
  /** 保留已有页面的新增入口，也可与 actions 一起使用。 */
  createButton?: ReactNode;
  /** 列表级操作，如批量修改、批量删除；不放单行操作。 */
  actions?: ReactNode;
  /** 右侧的视图、密度、字段和树形展开控制。 */
  displayControls?: ReactNode;
  /** 桌面端平铺，手机端收进抽屉。 */
  filters?: ReactNode;
  onReset?: () => void;
  /** 总数、已选数量等，由页面决定统计口径。 */
  summary?: ReactNode;
  /** 全部/我的等查询范围，也属于筛选区域。 */
  leading?: ReactNode;
  hasActiveFilters?: boolean;
}

/** 筛选与操作分区；手机端只保留吸顶操作栏，全部查询条件放在抽屉中。 */
export function ListToolbar({
  search,
  onSearchChange,
  searchPlaceholder = "搜索",
  createButton,
  actions,
  displayControls,
  filters,
  onReset,
  summary,
  leading,
  hasActiveFilters = false,
}: ListToolbarProps) {
  const isMobile = useIsMobile();
  const searchId = useId();
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [draftSearch, setDraftSearch] = useState(search);
  const active = hasActiveFilters || search.trim().length > 0;

  useEffect(() => {
    setDraftSearch(search);
  }, [search]);

  useEffect(() => {
    if (!isMobile || !drawerOpen || draftSearch === search) return;
    const timer = window.setTimeout(() => onSearchChange(draftSearch), 300);
    return () => window.clearTimeout(timer);
  }, [isMobile, drawerOpen, draftSearch, search, onSearchChange]);

  const handleDrawerChange = (nextOpen: boolean) => {
    // 关闭前提交尚在防抖中的关键词，避免快速点击「查看结果」丢失输入。
    if (!nextOpen && draftSearch !== search) onSearchChange(draftSearch);
    setDrawerOpen(nextOpen);
  };

  return (
    <>
      {!isMobile ? (
        <section aria-label="列表筛选" className="flex flex-wrap items-center gap-2">
          {leading}
          <SearchInput value={search} onChange={onSearchChange} placeholder={searchPlaceholder} />
          {filters}
          {onReset ? (
            <Button type="button" variant="outline" onClick={onReset}>重置</Button>
          ) : null}
        </section>
      ) : null}

      <ListActionBar summary={summary} controls={displayControls}>
        {createButton}
        {actions}
        {isMobile ? (
          <Sheet open={drawerOpen} onOpenChange={handleDrawerChange}>
            <SheetTrigger asChild>
              <Button type="button" variant="outline">
                <SlidersHorizontal />
                {active ? "筛选（已生效）" : "筛选"}
              </Button>
            </SheetTrigger>
            <SheetContent side="bottom" className="max-h-[85dvh]">
              <SheetHeader>
                <SheetTitle>筛选条件</SheetTitle>
                <SheetDescription>选择后立即生效，关闭抽屉即可查看结果。</SheetDescription>
              </SheetHeader>
              <div className="grid min-h-0 gap-4 overflow-y-auto px-4 [&_[data-slot=select-trigger]]:w-full">
                {leading}
                <div className="grid gap-2">
                  <Label htmlFor={searchId}>关键词</Label>
                  <Input
                    id={searchId}
                    value={draftSearch}
                    placeholder={searchPlaceholder}
                    onChange={(event) => setDraftSearch(event.target.value)}
                  />
                </div>
                {filters}
              </div>
              <SheetFooter>
                {onReset ? (
                  <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                      setDraftSearch("");
                      onReset();
                    }}
                  >
                    重置全部条件
                  </Button>
                ) : null}
                <SheetClose asChild>
                  <Button type="button">查看结果</Button>
                </SheetClose>
              </SheetFooter>
            </SheetContent>
          </Sheet>
        ) : null}
      </ListActionBar>
    </>
  );
}

/** 页面新增按钮的统一外观，供各页面复用 */
export function ToolbarCreateButton({
  children,
  onClick,
}: {
  children: ReactNode;
  onClick: () => void;
}) {
  return <Button onClick={onClick}>{children}</Button>;
}
