import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from "@rbac/ui/components/ui/dialog";
import type { EmailTemplateRow } from "@/types/email";

/**
 * 模板预览的示例值。
 *
 * 发送时的真实取值在 TemplateRenderer（按收件人反查管理员），预览拿不到
 * 收件人上下文，这里给一组可读的示例值看版式；字典外的键显示变量声明
 * 里的含义，让「哪个变量取不到值」在预览里一眼可见。
 */
const PREVIEW_VALUES: Record<string, string> = {
  name: "张三",
  username: "zhangsan",
  email: "zhangsan@example.com",
  site_name: "RBAC 演示平台",
  reset_time: "2026-12-17 10:00:00",
  fail_count: "5",
  lock_minutes: "30",
  notice_title: "年底系统维护窗口通知",
  notice_url: "https://rbac-demo.internal/notice/1",
  notice_summary: "本周六凌晨 2:00 进行例行维护升级。",
};

/** 替换 {{key}}：示例值优先，其次变量声明含义，最后回退键名 */
function renderWithSampleValues(text: string, variables: Record<string, string> | null): string {
  return text.replace(/\{\{(\w+)\}\}/g, (_, key: string) => {
    if (PREVIEW_VALUES[key] !== undefined) {
      return PREVIEW_VALUES[key];
    }
    return `〔${variables?.[key] ?? key}〕`;
  });
}

export interface TemplatePreviewDialogProps {
  template: EmailTemplateRow | null;
  onClose: () => void;
}

/**
 * 邮件模板预览。
 *
 * HTML 模板进 iframe 沙箱渲染，隔离后台页面样式；纯文本模板直接预格式化。
 * template 为 null 时关闭。
 */
export function TemplatePreviewDialog({ template, onClose }: TemplatePreviewDialogProps) {
  const variables = template?.variables ?? null;

  return (
    <Dialog open={template !== null} onOpenChange={(open) => (!open ? onClose() : undefined)}>
      <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>{template?.template_name ?? "模板预览"}</DialogTitle>
          <DialogDescription>
            变量以示例值预览；实际发送时按收件人上下文替换，取不到值的变量原样保留。
          </DialogDescription>
        </DialogHeader>

        {template === null ? null : (
          <div className="space-y-3">
            <div className="rounded-md border bg-muted/40 px-3 py-2 text-sm">
              <span className="text-muted-foreground">主题：</span>
              {renderWithSampleValues(template.subject ?? "", variables)}
            </div>
            {template.template_type === "text" ? (
              <div className="rounded-md border bg-background p-3 text-sm leading-relaxed whitespace-pre-wrap">
                {renderWithSampleValues(template.content ?? "", variables) || "（无正文）"}
              </div>
            ) : (
              <iframe
                title="模板预览"
                sandbox=""
                srcDoc={renderWithSampleValues(template.content ?? "", variables)}
                className="h-72 w-full rounded-md border bg-background"
              />
            )}
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}