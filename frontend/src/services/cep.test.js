import test from "node:test";
import assert from "node:assert/strict";
import { lookupCep } from "./cep.js";

test("preenche endereço a partir da resposta do ViaCEP", async () => {
  let requested;
  const result = await lookupCep("01001000", { fetcher: async url => {
    requested = url;
    return { ok: true, json: async () => ({ logradouro: "Praça da Sé", bairro: "Sé", localidade: "São Paulo", uf: "SP" }) };
  } });
  assert.equal(requested, "https://viacep.com.br/ws/01001000/json/");
  assert.equal(result, "Praça da Sé, Sé, São Paulo - SP");
});

test("não consulta CEP incompleto e trata inexistência e falha", async () => {
  let called = false;
  await assert.rejects(lookupCep("123", { fetcher: () => { called = true; } }), /invalid/);
  assert.equal(called, false);
  await assert.rejects(lookupCep("99999999", { fetcher: async () => ({ ok: true, json: async () => ({ erro: true }) }) }), /not_found/);
  await assert.rejects(lookupCep("01001000", { fetcher: async () => ({ ok: false }) }), /unavailable/);
  await assert.rejects(lookupCep("01001000", { fetcher: async () => { throw new TypeError("network"); } }), /network/);
});
