import test from "node:test";
import assert from "node:assert/strict";
import { parseMoney } from "./money.js";

test("converte valores para centavos sem arredondamento de ponto flutuante", () => {
  assert.equal(parseMoney("150,25"), 15025);
  assert.equal(parseMoney("2,5"), 250);
  assert.equal(parseMoney("0,01"), 1);
  assert.equal(parseMoney("1000000,00"), 100000000);
  for (const value of ["", "0", "-3", "1,234", "1.000,00", "1000000,01"]) assert.equal(parseMoney(value), null);
});
