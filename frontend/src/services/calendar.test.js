import test from "node:test";
import assert from "node:assert/strict";
import { calendarDays, shiftMonth } from "./calendar.js";

test("calendário usa semanas de domingo a sábado e respeita anos bissextos", () => {
  const february = calendarDays("2028-02");
  assert.equal(february.indexOf("2028-02-01"), 2);
  assert.equal(february.at(-1), "2028-02-29");
  assert.equal(calendarDays("2027-02").at(-1), "2027-02-28");
});

test("navegação mensal atravessa mudança de ano", () => {
  assert.equal(shiftMonth("2027-12", 1), "2028-01");
  assert.equal(shiftMonth("2027-01", -1), "2026-12");
});
