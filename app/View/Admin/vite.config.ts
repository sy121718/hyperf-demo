import path from "node:path";
import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";

export default defineConfig({
  plugins: [react(), tailwindcss()],
  // 后台部署在 /admin/ 下，资源路径与其他站点隔离
  base: "/admin/",
  resolve: {
    alias: {
      "@": path.resolve(import.meta.dirname, "./src"),
    },
  },
  build: {
    // 输出到 Hyperf 的 public/admin，与前台共用 public 根目录
    outDir: "../../../public/admin",
    emptyOutDir: true,
    rollupOptions: {
      output: {
        // 依赖按变更频率分桶：react 系与数据层很少动，单独成 chunk 后
        // 业务代码发版不会击穿它们的浏览器缓存（与 Index 同款口径）
        manualChunks(id: string) {
          if (!id.includes("node_modules")) {
            return;
          }
          if (
            /[\\/]node_modules[\\/](react|react-dom|scheduler|react-router|react-router-dom)[\\/]/.test(
              id,
            )
          ) {
            return "vendor-react";
          }
          if (id.includes("node_modules/@tanstack") || id.includes("node_modules/axios")) {
            return "vendor-data";
          }
          if (
            id.includes("node_modules/zod") ||
            id.includes("node_modules/react-hook-form") ||
            id.includes("node_modules/@hookform")
          ) {
            return "vendor-form";
          }
          return "vendor";
        },
      },
    },
  },
  server: {
    port: 5173,
    proxy: {
      "/api": {
        target: "http://127.0.0.1:9501",
        changeOrigin: true,
      },
    },
  },
});
