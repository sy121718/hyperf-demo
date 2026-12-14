import { z } from "zod";

export const adminFormSchema = z
  .object({
    username: z.string().min(3, "用户名至少 3 个字符").max(50),
    password: z.string().max(100),
    name: z.string().max(50),
    email: z.string().max(100),
    phone: z.string().max(20),
    status: z.union([z.literal(0), z.literal(1)]),
    role_ids: z.array(z.number()),
  })
  .superRefine((values, ctx) => {
    // 只在有输入时校验格式，空串代表未填写。
    if (values.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email)) {
      ctx.addIssue({ code: "custom", path: ["email"], message: "邮箱格式不正确" });
    }
    if (values.password && values.password.length < 6) {
      ctx.addIssue({ code: "custom", path: ["password"], message: "密码至少 6 位" });
    }
  });

export type AdminFormValues = z.infer<typeof adminFormSchema>;

export const ADMIN_FORM_DEFAULTS: AdminFormValues = {
  username: "",
  password: "",
  name: "",
  email: "",
  phone: "",
  status: 1,
  role_ids: [],
};
