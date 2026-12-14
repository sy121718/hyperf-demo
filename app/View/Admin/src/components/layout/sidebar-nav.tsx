import { useEffect, useId, useMemo, useRef, useState } from "react";
import { NavLink, useLocation } from "react-router-dom";
import {
  Activity,
  Bell,
  Circle,
  LayoutDashboard,
  Pin,
  PinOff,
  Settings,
  type LucideIcon,
} from "lucide-react";

import { Button } from "@rbac/ui/components/ui/button";
import { cn } from "@rbac/ui/lib/utils";
import { MENU_TYPE, type MenuNode } from "@/types/menu";

/**
 * 一级图标栏 + 二级面板。
 *
 * 交互约定：
 * - 鼠标悬停一级分组立即展开；点击也可展开或收起；
 * - 点二级链接后除非已固定，否则面板自动收起；
 * - 图钉可固定面板，固定后切换页面不收起；
 * - 自动选中只在首次进入（含深链接刷新）时发生一次，
 *   否则点完菜单收起后会被路径变化重新展开。
 */

/**
 * 一级分组图标。
 *
 * 不用 `import * as icons from "lucide-react"` 做动态查表——
 * 那会把上千个图标全打进产物。分组只有几个，显式映射即可。
 */
const GROUP_ICONS: Record<string, LucideIcon> = {
  system_group: Settings,
  ops_group: Activity,
  notify_group: Bell,
};

function resolveIcon(menuCode: string): LucideIcon {
  return GROUP_ICONS[menuCode] ?? Circle;
}

/** 一级分组类型，手机端导航也复用 */
export type MenuGroup = MenuNode;

export interface SidebarNavProps {
  menus: MenuNode[];
}

/** 菜单节点取显示名，title 优先于 menu_name */
export function groupLabel(node: MenuNode): string {
  return node.title ?? node.menu_name;
}

/**
 * 一级项是否本身就是可跳转页面.
 *
 * 条件是「没有可见子项 + 不是目录 + 配了 path」。这类一级项再点开一个
 * 只有它自己的二级面板没有意义，直接跳转更顺手。
 */
export function isLeafGroup(node: MenuNode): boolean {
  const hasVisibleChildren = (node.children ?? []).some((child) => child.is_hidden !== 1);
  return !hasVisibleChildren && node.type !== MENU_TYPE.DIRECTORY && !!node.path;
}

export function SidebarNav({ menus }: SidebarNavProps) {
  const location = useLocation();
  const panelId = useId();

  const groups = useMemo(() => menus.filter((node) => node.is_hidden !== 1), [menus]);

  const [activeId, setActiveId] = useState<number | null>(null);
  const [pinned, setPinned] = useState(false);
  const openedByHover = useRef(false);
  const hoverCloseTimer = useRef<number | undefined>(undefined);

  useEffect(() => () => window.clearTimeout(hoverCloseTimer.current), []);

  /** 首次自动选中只做一次，之后的路径变化不再干预面板开合 */
  const autoSelected = useRef(false);

  useEffect(() => {
    if (autoSelected.current || groups.length === 0) {
      return;
    }

    const matched = groups.find((group) => {
      if (group.path && location.pathname.startsWith(group.path)) {
        return true;
      }
      const walk = (nodes: MenuNode[] | undefined): boolean =>
        (nodes ?? []).some(
          (child) =>
            (child.path ? location.pathname.startsWith(child.path) : false) || walk(child.children),
        );
      return walk(group.children);
    });

    autoSelected.current = true;
    if (matched) {
      setActiveId(matched.id);
    }
  }, [groups, location.pathname]);

  /** 点在面板外或按 Esc 时收起，固定状态除外。 */
  useEffect(() => {
    if (pinned || activeId === null) {
      return;
    }

    const handlePointerDown = (event: MouseEvent) => {
      const target = event.target as HTMLElement | null;
      if (target?.closest("[data-sidebar-root]")) {
        return;
      }
      setActiveId(null);
    };

    const handleEscape = (event: KeyboardEvent) => {
      if (event.key !== "Escape" || event.defaultPrevented) return;
      if (document.getElementById(panelId)?.contains(document.activeElement)) {
        document.querySelector<HTMLButtonElement>(`[aria-controls="${panelId}"]`)?.focus();
      }
      setActiveId(null);
    };

    document.addEventListener("mousedown", handlePointerDown);
    document.addEventListener("keydown", handleEscape);
    return () => {
      document.removeEventListener("mousedown", handlePointerDown);
      document.removeEventListener("keydown", handleEscape);
    };
  }, [pinned, activeId, panelId]);

  const activeGroup = groups.find((group) => group.id === activeId) ?? null;

  const handleGroupHover = (id: number) => {
    if (pinned || activeId === id) return;
    openedByHover.current = true;
    setActiveId(id);
  };

  const cancelHoverClose = () => window.clearTimeout(hoverCloseTimer.current);

  const scheduleHoverClose = () => {
    if (pinned || !openedByHover.current || document.getElementById(panelId)?.contains(document.activeElement)) return;
    // 留出跨过浮层与图标栏之间间隙的时间；移入任一区域即取消收起。
    hoverCloseTimer.current = window.setTimeout(() => setActiveId(null), 180);
  };

  const handleGroupClick = (id: number) => {
    cancelHoverClose();
    // 鼠标先触发悬停再触发点击，第一次点击应保留面板而不是关掉它。
    const wasHoverOpen = openedByHover.current && activeId === id;
    openedByHover.current = false;
    if (wasHoverOpen) return;
    if (activeId === id) {
      // 已展开：固定时只取消固定，未固定则收起
      if (pinned) {
        setPinned(false);
      } else {
        setActiveId(null);
      }
      return;
    }
    setActiveId(id);
  };

  // 临时面板不占正文宽度，导航时可以立即关闭，不需要等布局变化。
  const closeIfNotPinned = () => {
    if (!pinned) setActiveId(null);
  };

  return (
    <div
      className="relative hidden h-svh shrink-0 md:flex"
      data-sidebar-root
      onPointerEnter={cancelHoverClose}
      onFocusCapture={cancelHoverClose}
      onPointerLeave={(event) => {
        if (event.pointerType === "mouse") scheduleHoverClose();
      }}
    >
      <nav className="flex w-[76px] shrink-0 flex-col items-center gap-1 border-r border-sidebar-border bg-sidebar py-3">
        <div className="mb-3 flex size-10 items-center justify-center rounded-xl bg-primary text-sm font-semibold tracking-tight text-primary-foreground shadow-sm">
          RB
        </div>

        {/* 概览不依赖后端菜单，固定在最上方，任何角色都能回到首页 */}
        <NavLink
          to="/"
          end
          title="概览"
          className={({ isActive }) =>
            cn(
              "relative flex w-[62px] flex-col items-center gap-1 rounded-lg px-1 py-2.5 text-[11px] leading-tight transition-all duration-150",
              isActive
                ? "bg-sidebar-accent font-medium text-sidebar-accent-foreground"
                : "text-muted-foreground hover:bg-sidebar-accent/60 hover:text-foreground",
            )
          }
        >
          {({ isActive }) => (
            <>
              <span
                className={cn(
                  "absolute top-1/2 left-0 h-6 w-0.5 -translate-y-1/2 rounded-full bg-primary transition-opacity",
                  isActive ? "opacity-100" : "opacity-0",
                )}
              />
              <LayoutDashboard className={cn("size-5 transition-colors", isActive && "text-primary")} />
              <span className="line-clamp-2 text-center">概览</span>
            </>
          )}
        </NavLink>

        {groups.map((group) => {
          const Icon = resolveIcon(group.menu_code);
          const selected = group.id === activeId;
          const itemClass = cn(
            "relative flex w-[62px] flex-col items-center gap-1 rounded-lg px-1 py-2.5 text-[11px] leading-tight transition-all duration-150",
            selected
              ? "bg-sidebar-accent font-medium text-sidebar-accent-foreground"
              : "text-muted-foreground hover:bg-sidebar-accent/60 hover:text-foreground",
          );
          const iconRow = (
            <>
              {/* 选中态左侧的强调条，替代整块高亮的笨重感 */}
              <span
                className={cn(
                  "absolute top-1/2 left-0 h-6 w-0.5 -translate-y-1/2 rounded-full bg-primary transition-opacity",
                  selected ? "opacity-100" : "opacity-0",
                )}
              />
              <Icon className={cn("size-5 transition-colors", selected && "text-primary")} />
              <span className="line-clamp-2 text-center">{groupLabel(group)}</span>
            </>
          );

          // 无子项且不是目录：一级项本身就是页面，直接跳转，
          // 不再展开一个只有它自己的空面板
          if (isLeafGroup(group)) {
            return (
              <NavLink
                key={group.id}
                to={group.path as string}
                title={groupLabel(group)}
                className={({ isActive }) => cn(itemClass, isActive && "bg-sidebar-accent")}
              >
                {iconRow}
              </NavLink>
            );
          }

          return (
            <button
              key={group.id}
              type="button"
              title={groupLabel(group)}
              aria-expanded={selected}
              aria-controls={selected ? panelId : undefined}
              onPointerEnter={(event) => {
                if (event.pointerType === "mouse") handleGroupHover(group.id);
              }}
              onClick={() => handleGroupClick(group.id)}
              className={itemClass}
            >
              {iconRow}
            </button>
          );
        })}
      </nav>

      {activeGroup ? (
        <aside
          id={panelId}
          aria-label={groupLabel(activeGroup)}
          className={cn(
            "flex w-56 shrink-0 flex-col overflow-hidden border-sidebar-border",
            pinned
              ? "h-full border-r bg-sidebar"
              : "absolute top-3 left-full z-30 ml-2 max-h-[calc(100%-1.5rem)] rounded-xl border bg-popover shadow-lg motion-safe:animate-in motion-safe:fade-in motion-safe:slide-in-from-left-2 motion-safe:duration-150",
          )}
        >
          <div className="flex h-14 shrink-0 items-center justify-between gap-2 border-b border-sidebar-border px-4">
            <span className="truncate text-sm font-semibold tracking-tight">{groupLabel(activeGroup)}</span>
            <Button
              variant="ghost"
              size="icon-xs"
              aria-label={pinned ? "取消固定" : "固定展开"}
              title={pinned ? "取消固定" : "固定展开"}
              className={cn(pinned && "text-primary")}
              onClick={() => {
                cancelHoverClose();
                openedByHover.current = false;
                setPinned((prev) => !prev);
              }}
            >
              {pinned ? <Pin /> : <PinOff />}
            </Button>
          </div>

          <div className="min-h-0 flex-1 overflow-y-auto px-2 py-3">
            {activeGroup.type === MENU_TYPE.MENU && activeGroup.path ? (
              <NavLink
                to={activeGroup.path}
                onClick={closeIfNotPinned}
                className={({ isActive }) =>
                  cn(
                    "mb-1 block truncate rounded-md px-2.5 py-2 text-sm transition-colors",
                    isActive
                      ? "bg-sidebar-accent font-medium text-sidebar-accent-foreground"
                      : "text-sidebar-foreground/80 hover:bg-sidebar-accent/60",
                  )
                }
              >
                {groupLabel(activeGroup)}
              </NavLink>
            ) : null}

            <SubMenu nodes={activeGroup.children ?? []} onNavigate={closeIfNotPinned} />
          </div>

          <div className="shrink-0 border-t border-sidebar-border px-4 py-3 text-[11px] text-muted-foreground">
            {pinned ? "面板已固定" : "点击空白处收起"}
          </div>
        </aside>
      ) : null}
    </div>
  );
}

/** 二级及更深层菜单。目录作为分组标题，不生成链接 */
function SubMenu({ nodes, onNavigate }: { nodes: MenuNode[]; onNavigate: () => void }) {
  const visible = nodes.filter((node) => node.is_hidden !== 1);
  if (visible.length === 0) {
    return null;
  }

  return (
    <ul className="space-y-0.5">
      {visible.map((node) => {
        const isDirectory = node.type === MENU_TYPE.DIRECTORY || !node.path;
        return (
          <li key={node.id}>
            {isDirectory ? (
              <p className="px-2.5 pt-3 pb-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase">
                {groupLabel(node)}
              </p>
            ) : (
              <NavLink
                to={node.path as string}
                onClick={onNavigate}
                className={({ isActive }) =>
                  cn(
                    "block truncate rounded-md px-2.5 py-2 text-sm transition-colors",
                    isActive
                      ? "bg-sidebar-accent font-medium text-sidebar-accent-foreground"
                      : "text-sidebar-foreground/80 hover:bg-sidebar-accent/60 hover:text-foreground",
                  )
                }
              >
                {groupLabel(node)}
              </NavLink>
            )}
            {node.children?.length ? (
              <div className="pl-2">
                <SubMenu nodes={node.children} onNavigate={onNavigate} />
              </div>
            ) : null}
          </li>
        );
      })}
    </ul>
  );
}
