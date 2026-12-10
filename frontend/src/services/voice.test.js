import test from "node:test";
import assert from "node:assert/strict";
import { appendTranscript, recognitionError } from "./voice.js";

test("o ditado preserva o texto existente e respeita o limite", () => {
  assert.equal(appendTranscript("Olá", "  mundo  "), "Olá mundo");
  assert.equal(appendTranscript("Olá ", "mundo"), "Olá mundo");
  assert.equal(appendTranscript("Olá", " "), "Olá");
  assert.equal(appendTranscript("abc", "def", 5), "abc d");
});

test("erros de reconhecimento apresentam orientações legíveis", () => {
  assert.match(recognitionError("not-allowed"), /permissões/);
  assert.match(recognitionError("no-speech"), /Nenhuma fala/);
  assert.match(recognitionError("network"), /conexão/);
});
