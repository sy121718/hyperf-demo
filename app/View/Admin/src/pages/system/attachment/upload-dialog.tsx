import { useRef, useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { FileUp, X } from "lucide-react";
import { toast } from "sonner";

import { Button } from "@rbac/ui/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@rbac/ui/components/ui/dialog";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@rbac/ui/components/ui/select";
import { SubmitButton } from "@/components/shared/submit-button";
import { uploadAttachmentFile } from "@/api/attachment";
import { getFileCategoryList } from "@/api/file-category";
import { queryKeys } from "@/lib/query-keys";
import { formatFileSize } from "@/lib/format";

/**
 * 真实文件上传对话框（multipart）。
 *
 * 扩展名白名单与大小上限以后端 config/autoload/attachment.php 为准，
 * 这里只做提交前的客户端预检，减少一次无谓的往返；
 * 最终判定仍在后端（PermissionMiddleware 之后的 UploadFile Action）。
 */

/** 与后端 UPLOAD_MAX_SIZE 默认值一致（10MB） */
const MAX_SIZE_BYTES = 10 * 1024 * 1024;

/** accept 列表与后端扩展名白名单保持同步 */
const ACCEPT_EXTENSIONS = [
  ".jpg", ".jpeg", ".png", ".gif", ".webp", ".bmp",
  ".pdf", ".doc", ".docx", ".xls", ".xlsx", ".ppt", ".pptx",
  ".csv", ".txt", ".md",
  ".zip", ".rar", ".7z", ".tar", ".gz",
  ".mp3", ".wav", ".flac", ".mp4", ".mov", ".avi", ".mkv",
].join(",");

function validateFile(file: File): string | null {
  const dot = file.name.lastIndexOf(".");
  const extension = dot === -1 ? "" : file.name.slice(dot).toLowerCase();

  if (!extension) {
    return "文件缺少扩展名，无法识别类型";
  }
  if (!ACCEPT_EXTENSIONS.includes(extension)) {
    return `不支持的文件类型：${extension}`;
  }
  if (file.size === 0) {
    return "文件内容为空";
  }
  if (file.size > MAX_SIZE_BYTES) {
    return `文件大小不能超过 ${formatFileSize(MAX_SIZE_BYTES)}`;
  }

  return null;
}

export function UploadAttachmentDialog({
  open,
  onOpenChange,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const queryClient = useQueryClient();
  const inputRef = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [fileError, setFileError] = useState<string | null>(null);
  // 空串表示不指定分类；后端 category_id 为 nullable，缺省即可
  const [categoryId, setCategoryId] = useState<string>("");

  // 分类候选只在弹窗打开时拉取，关闭状态不占请求
  const { data: categoryPage } = useQuery({
    queryKey: queryKeys.fileCategory.list({ limit: 100 }),
    queryFn: () => getFileCategoryList({ limit: 100 }),
    enabled: open,
  });
  const categories = categoryPage?.list ?? [];

  const reset = () => {
    setFile(null);
    setFileError(null);
    setCategoryId("");
    if (inputRef.current) {
      inputRef.current.value = "";
    }
  };

  const mutation = useMutation({
    mutationFn: (selected: File) =>
      uploadAttachmentFile(selected, categoryId === "" ? undefined : Number(categoryId)),
    onSuccess: () => {
      toast.success("文件上传成功");
      void queryClient.invalidateQueries({ queryKey: queryKeys.attachment.all });
      onOpenChange(false);
      reset();
    },
  });

  const handleSelect = (selected: File | undefined) => {
    if (!selected) {
      return;
    }
    const error = validateFile(selected);
    setFileError(error);
    setFile(error === null ? selected : null);
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) {
          reset();
        }
        onOpenChange(next);
      }}
    >
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>上传文件</DialogTitle>
          <DialogDescription>
            文件将保存到服务器，单文件最大 {formatFileSize(MAX_SIZE_BYTES)}。
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-3">
          <input
            ref={inputRef}
            type="file"
            accept={ACCEPT_EXTENSIONS}
            className="hidden"
            onChange={(event) => handleSelect(event.target.files?.[0])}
          />

          {file === null ? (
            <button
              type="button"
              onClick={() => inputRef.current?.click()}
              className="flex w-full flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border px-4 py-10 text-muted-foreground transition-colors hover:border-foreground/30 hover:text-foreground"
            >
              <FileUp className="size-8" />
              <span className="text-sm">点击选择文件</span>
              <span className="text-xs">支持图片、文档、压缩包与音视频</span>
            </button>
          ) : (
            <div className="flex items-center justify-between gap-3 rounded-lg border border-border px-4 py-3">
              <div className="min-w-0">
                <p className="truncate text-sm font-medium">{file.name}</p>
                <p className="text-xs text-muted-foreground">
                  {formatFileSize(file.size)}
                </p>
              </div>
              <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                title="重新选择"
                onClick={() => {
                  reset();
                  inputRef.current?.click();
                }}
              >
                <X />
              </Button>
            </div>
          )}

          {fileError !== null ? (
            <p className="text-sm text-destructive">{fileError}</p>
          ) : null}

          {categories.length > 0 ? (
            <div className="space-y-1.5">
              <p className="text-sm font-medium">所属分类</p>
              <Select value={categoryId} onValueChange={setCategoryId}>
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="不指定分类" />
                </SelectTrigger>
                <SelectContent>
                  {categories.map((category) => (
                    <SelectItem key={category.id} value={String(category.id)}>
                      {category.category_name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          ) : null}
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            onClick={() => {
              reset();
              onOpenChange(false);
            }}
          >
            取消
          </Button>
          <SubmitButton
            type="button"
            disabled={file === null}
            pending={mutation.isPending}
            pendingText="上传中"
            onClick={() => {
              if (file !== null) {
                mutation.mutate(file);
              }
            }}
          >
            上传
          </SubmitButton>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}