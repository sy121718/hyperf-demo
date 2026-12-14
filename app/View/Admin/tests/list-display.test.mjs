import assert from "node:assert/strict";
import test from "node:test";

import { visibleListColumns } from "../src/lib/use-list-display.ts";

const columns = [
  { key: "name" },
  { key: "status" },
  { key: "email" },
  { key: "actions" },
];

// 展示设置不能让主标识、行操作消失，也不能修改原列定义。
test("默认保留全部字段及顺序", () => {
  assert.deepEqual(visibleListColumns(columns, new Set()), columns);
});

test("只隐藏指定的普通字段", () => {
  assert.deepEqual(visibleListColumns(columns, new Set(["status"])).map((column) => column.key), ["name", "email", "actions"]);
  assert.equal(columns.length, 4);
});

test("隐藏全部字段时仍保留主标识和操作", () => {
  assert.deepEqual(visibleListColumns(columns, new Set(columns.map((column) => column.key))).map((column) => column.key), ["name", "actions"]);
});

test("过期字段标识不影响当前列表", () => {
  assert.deepEqual(visibleListColumns(columns, new Set(["removed_field"])), columns);
});

test("只读列表至少保留首列", () => {
  assert.deepEqual(visibleListColumns(columns.slice(0, 3), new Set(["name", "status", "email"])), [columns[0]]);
});

test("空列定义可安全处理", () => {
  assert.deepEqual(visibleListColumns([], new Set(["name"])), []);
});
