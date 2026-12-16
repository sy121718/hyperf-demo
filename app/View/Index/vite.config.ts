import path from "node:path";
import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";

export default defineConfig({
  plugins: [react(), tailwindcss()],
  base: "/",
  resolve: {
    alias: {
      "@": path.resolve(import.meta.dirname, "./src"),
    },
  },
  build: {
    // 前台占用 public 根，必须与后台共用同一目录
    outDir: "../../../public",
    // 关键：不能清空，否则会把 public/admin 一起删掉
    emptyOutDir: false,
    rollupOptions: {
      output: {
        // 依赖按变更频率分桶：react 系与数据层很少动，单独成 chunk 后
        // 业务代码发版不会击穿它们的浏览器缓存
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
    port: 5174,
    proxy: {
      "/api": {
        target: "http://127.0.0.1:9501",
        changeOrigin: true,
      },
    },
  },
});
