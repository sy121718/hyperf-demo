import type { ReactNode } from "react";

export interface ListActionBarProps {
  children?: ReactNode;
  summary?: ReactNode;
  controls?: ReactNode;
}

/** 作为列表的兄弟节点吸顶；抵消 main 的响应式顶部内边距，避免上方缝隙露出滚动内容。 */
export function ListActionBar({ children, summary, controls }: ListActionBarProps) {
  return (
    <section
      aria-label="列表操作"
      className="sticky -top-4 z-20 -mx-4 flex flex-wrap items-center gap-2 border-b bg-background px-4 py-3 md:-top-6 md:-mx-6 md:px-6 lg:-top-8 lg:-mx-8 lg:px-8"
    >
      <div className="flex min-w-0 flex-wrap items-center gap-2">{children}</div>
      <div className="ml-auto flex flex-wrap items-center justify-end gap-3">
        {summary ? <div className="text-sm text-muted-foreground">{summary}</div> : null}
        {controls}
      </div>
    </section>
  );
}
