import { Component, type ErrorInfo, type ReactNode } from "react";
import { TriangleAlert } from "lucide-react";

import { Button } from "#components/ui/button";

interface ErrorBoundaryProps {
  children: ReactNode;
}

interface ErrorBoundaryState {
  error: Error | null;
}

/**
 * 顶层错误边界.
 *
 * React 组件树里任何未被捕获的渲染异常都会卸载整棵树（白屏）。
 * 两个站点都在入口用本组件包住路由，异常时展示兜底页而不是白屏，
 * 用户可一键刷新恢复；错误详情打到控制台便于排查。
 *
 * 这里是全仓库唯一的 class 组件：错误边界必须实现
 * getDerivedStateFromError / componentDidCatch，React 19 没有
 * hook 等价物，属于「函数组件 + Hooks」规范的既定例外。
 *
 * 注意：只兜渲染期异常。事件处理器与异步回调里的异常不会经过这里，
 * 数据请求的失败态由 react-query 的 isError 各自处理。
 */
export class ErrorBoundary extends Component<
  ErrorBoundaryProps,
  ErrorBoundaryState
> {
  override state: ErrorBoundaryState = { error: null };

  static getDerivedStateFromError(error: Error): ErrorBoundaryState {
    return { error };
  }

  override componentDidCatch(error: Error, info: ErrorInfo): void {
    console.error("[ErrorBoundary] 渲染异常:", error, info.componentStack);
  }

  override render(): ReactNode {
    if (this.state.error === null) {
      return this.props.children;
    }

    return (
      <div className="flex min-h-svh flex-col items-center justify-center gap-6 p-6 text-center">
        <TriangleAlert className="size-12 text-destructive" aria-hidden />
        <div className="space-y-2">
          <h1 className="text-xl font-semibold">页面出了点问题</h1>
          <p className="max-w-md text-sm text-muted-foreground">
            渲染过程中发生了意外错误。刷新页面通常可以恢复；
            若反复出现，请把控制台中的错误信息反馈给管理员。
          </p>
        </div>
        <Button onClick={() => window.location.reload()}>刷新页面</Button>
      </div>
    );
  }
}