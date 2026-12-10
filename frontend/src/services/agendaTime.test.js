import test from "node:test";
import assert from "node:assert/strict";
import { todayInBrasilia } from "./agendaTime.js";

test("a data atual da agenda segue Brasília mesmo próximo da meia-noite UTC", () => {
  assert.equal(todayInBrasilia(new Date("2027-01-12T02:59:00Z")), "2027-01-11");
  assert.equal(todayInBrasilia(new Date("2027-01-12T03:00:00Z")), "2027-01-12");
});
