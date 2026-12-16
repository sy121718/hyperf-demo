import js from "@eslint/js";
import globals from "globals";
import reactHooks from "eslint-plugin-react-hooks";
import reactRefresh from "eslint-plugin-react-refresh";
import tseslint from "typescript-eslint";

/**
 * 前端 workspace 统一 lint 配置（flat config，ESLint 10）。
 *
 * 覆盖 Admin / Index / Shared 三个包；构建产物与依赖目录跳过。
 * 规则基线：js.recommended + ts.recommended + react-hooks 推荐规则。
 * react-refresh 只导出组件规则设为 warn：shadcn 原子组件允许
 * 伴随导出 variants 等常量，不阻断构建。
 */
export default tseslint.config(
  { ignores: ["**/dist/**", "**/node_modules/**"] },
  js.configs.recommended,
  ...tseslint.configs.recommended,
  {
    files: ["**/*.{ts,tsx}"],
    languageOptions: {
      ecmaVersion: 2022,
      globals: { ...globals.browser },
    },
    plugins: {
      "react-hooks": reactHooks,
      "react-refresh": reactRefresh,
    },
    rules: {
      ...reactHooks.configs.recommended.rules,
      "react-refresh/only-export-components": ["warn", { allowConstantExport: true }],
      // react-hooks v7 新增的严格规则：存量代码普遍采用「effect 同步外部数据到
      // state」模式（弹窗打开重置表单、路由变化高亮菜单等），语义正确但触发告警。
      // 先降为 warn 保持 lint 门禁可用，后续按页面逐个迁移到渲染期派生或 key 重置。
      "react-hooks/set-state-in-effect": "warn",
      "react-hooks/static-components": "warn",
    },
  },
  {
    // 构建配置文件运行在 Node 环境
    files: ["**/vite.config.ts"],
    languageOptions: {
      globals: { ...globals.node },
    },
  },
);