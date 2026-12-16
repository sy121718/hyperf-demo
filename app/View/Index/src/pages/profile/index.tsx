import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { toast } from "sonner";

import { Badge } from "@rbac/ui/components/ui/badge";
import { Button } from "@rbac/ui/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@rbac/ui/components/ui/card";
import { Skeleton } from "@rbac/ui/components/ui/skeleton";
import { changePassword, getProfile } from "@/api/account";
import { formatDateTime } from "@/lib/format";

const passwordSchema = z
  .object({
    old_password: z.string().min(1, "请输入当前密码"),
    new_password: z.string().min(6, "新密码至少 6 位"),
    confirm_password: z.string().min(1, "请再次输入新密码"),
  })
  .refine((values) => values.new_password === values.confirm_password, {
    message: "两次输入的新密码不一致",
    path: ["confirm_password"],
  });

type PasswordFormValues = z.infer<typeof passwordSchema>;

const inputClassName =
  "h-9 w-full rounded-md border border-input bg-background px-3 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50";

export default function ProfilePage() {
  const [submitting, setSubmitting] = useState(false);

  const { data: profile, isLoading } = useQuery({
    queryKey: ["profile", "me"],
    queryFn: getProfile,
  });

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<PasswordFormValues>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { old_password: "", new_password: "", confirm_password: "" },
  });

  const onSubmit = handleSubmit(async (values) => {
    setSubmitting(true);
    try {
      await changePassword({
        old_password: values.old_password,
        new_password: values.new_password,
      });
      reset();
      toast.success("密码修改成功");
    } finally {
      setSubmitting(false);
    }
  });

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-semibold">个人中心</h1>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">个人信息</CardTitle>
          <CardDescription>当前登录账号的基本信息</CardDescription>
        </CardHeader>
        <CardContent>
          {isLoading && <Skeleton className="h-40 w-full" />}

          {!isLoading && profile && (
            <dl className="grid grid-cols-1 gap-x-8 gap-y-3 text-sm sm:grid-cols-2">
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">用户名</dt>
                <dd className="font-medium">{profile.username}</dd>
              </div>
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">账号编码</dt>
                <dd>{profile.admin_code}</dd>
              </div>
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">姓名</dt>
                <dd>{profile.name || "-"}</dd>
              </div>
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">手机号</dt>
                <dd>{profile.phone || "-"}</dd>
              </div>
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">邮箱</dt>
                <dd className="truncate">{profile.email || "-"}</dd>
              </div>
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">状态</dt>
                <dd>{profile.status === 1 ? "正常" : "禁用"}</dd>
              </div>
              <div className="flex items-center justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">角色</dt>
                <dd className="flex flex-wrap justify-end gap-1">
                  {profile.roles.length === 0 && "-"}
                  {profile.roles.map((role) => (
                    <Badge key={role.id} variant="secondary">
                      {role.role_name}
                    </Badge>
                  ))}
                </dd>
              </div>
              <div className="flex justify-between gap-4 border-b pb-2">
                <dt className="text-muted-foreground">最近登录</dt>
                <dd>{formatDateTime(profile.last_login_time)}</dd>
              </div>
            </dl>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle className="text-base">修改密码</CardTitle>
          <CardDescription>
            新密码不能与用户名相同、不能为纯数字、不能与旧密码相同
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={onSubmit} className="max-w-sm space-y-4">
            <div className="space-y-2">
              <label htmlFor="old_password" className="text-sm font-medium">
                当前密码
              </label>
              <input
                id="old_password"
                type="password"
                autoComplete="current-password"
                className={inputClassName}
                {...register("old_password")}
              />
              {errors.old_password && (
                <p className="text-sm text-destructive">{errors.old_password.message}</p>
              )}
            </div>

            <div className="space-y-2">
              <label htmlFor="new_password" className="text-sm font-medium">
                新密码
              </label>
              <input
                id="new_password"
                type="password"
                autoComplete="new-password"
                className={inputClassName}
                {...register("new_password")}
              />
              {errors.new_password && (
                <p className="text-sm text-destructive">{errors.new_password.message}</p>
              )}
            </div>

            <div className="space-y-2">
              <label htmlFor="confirm_password" className="text-sm font-medium">
                确认新密码
              </label>
              <input
                id="confirm_password"
                type="password"
                autoComplete="new-password"
                className={inputClassName}
                {...register("confirm_password")}
              />
              {errors.confirm_password && (
                <p className="text-sm text-destructive">
                  {errors.confirm_password.message}
                </p>
              )}
            </div>

            <Button type="submit" disabled={submitting}>
              {submitting ? "提交中…" : "修改密码"}
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  );
}