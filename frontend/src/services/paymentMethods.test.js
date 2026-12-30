import test from "node:test";
import assert from "node:assert/strict";
import { paymentMethodLabel, paymentMethods } from "./paymentMethods.js";

test("mostra a forma de pagamento e identifica pagamentos anteriores sem informação", () => {
  assert.equal(paymentMethodLabel("pix"), "Pix");
  assert.equal(paymentMethodLabel("credit_card"), "Cartão de crédito");
  assert.equal(paymentMethodLabel(null), "Não informada");
  assert.equal(paymentMethodLabel("unknown"), "Não informada");
  assert.equal(Object.keys(paymentMethods).length, 7);
});
