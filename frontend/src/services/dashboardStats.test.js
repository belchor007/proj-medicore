import test from "node:test";
import assert from "node:assert/strict";
import { dashboardStats } from "./dashboardStats.js";

test("o resumo exclui cancelamentos do total e conta cada situação", () => {
  assert.deepEqual(dashboardStats([
    { status: "scheduled" }, { status: "confirmed" }, { status: "confirmed" },
    { status: "arrived" }, { status: "completed" }, { status: "cancelled" },
  ]), { total: 5, confirmed: 2, arrived: 1, completed: 1 });
  assert.deepEqual(dashboardStats([]), { total: 0, confirmed: 0, arrived: 0, completed: 0 });
});
