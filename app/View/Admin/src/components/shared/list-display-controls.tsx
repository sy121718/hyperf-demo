import type { ReactNode } from "react";
import { Columns3, LayoutGrid, Rows3, Table2 } from "lucide-react";

import { Button } from "@rbac/ui/components/ui/button";
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@rbac/ui/components/ui/dropdown-menu";
import type { ListDisplayState } from "@/lib/use-list-display";
import { useIsMobile } from "@/lib/use-responsive-list";

interface ListDisplayControlsProps {
  columns: Array<{ key: string; header: ReactNode }>;
  display: ListDisplayState;
  /** 树形列表的全部展开/收起等展示操作。 */
  children?: ReactNode;
}

/** 展示操作统一放在右侧，不与查询条件或写入操作混用。 */
export function ListDisplayControls({ columns, display, children }: ListDisplayControlsProps) {
  const isMobile = useIsMobile();

  return (
    <div role="group" aria-label="列表显示设置" className="flex flex-wrap items-center gap-2">
      {children}
      {!isMobile ? (
        <>
          <Button
            type="button"
            size="sm"
            variant="outline"
            onClick={() => display.setView(display.view === "table" ? "cards" : "table")}
          >
            {display.view === "table" ? <LayoutGrid /> : <Table2 />}
            {display.view === "table" ? "切换卡片" : "切换表格"}
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => display.setDensity(display.density === "comfortable" ? "compact" : "comfortable")}
          >
            <Rows3 />
            {display.density === "comfortable" ? "切换紧凑" : "切换宽松"}
          </Button>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button type="button" variant="outline" size="sm"><Columns3 />显示字段</Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="max-h-80 overflow-y-auto">
              <DropdownMenuGroup>
                <DropdownMenuLabel>显示字段</DropdownMenuLabel>
                {columns.map((column, index) => {
                  const required = index === 0 || column.key === "actions";
                  return (
                    <DropdownMenuCheckboxItem
                      key={column.key}
                      disabled={required}
                      checked={required || !display.hiddenColumns.has(column.key)}
                      onCheckedChange={(checked) => display.setColumnVisible(column.key, checked === true)}
                      onSelect={(event) => event.preventDefault()}
                    >
                      {typeof column.header === "string" ? column.header : column.key}
                    </DropdownMenuCheckboxItem>
                  );
                })}
              </DropdownMenuGroup>
              <DropdownMenuSeparator />
              <DropdownMenuItem onSelect={display.resetColumns}>恢复全部字段</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </>
      ) : null}
    </div>
  );
}
