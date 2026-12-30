import test from "node:test";
import assert from "node:assert/strict";
import { whatsappLink } from "./whatsapp.js";

test("prepara conversa com celular brasileiro, exame e horário de Brasília", () => {
  const appointment = { patient: { name: "Ana fictícia", phone: "+55 (61) 99999-1234" }, procedure_name: "Exame fictício", starts_at: "2027-01-12 09:30:00" };
  const link = new URL(whatsappLink(appointment));
  assert.equal(link.origin + link.pathname, "https://wa.me/5561999991234");
  assert.match(link.searchParams.get("text"), /Ana fictícia.*Exame fictício.*12\/01\/2027.*09:30/);
  assert.equal(whatsappLink({ ...appointment, patient: { ...appointment.patient, phone: "1234" } }), null);
  assert.equal(whatsappLink({ ...appointment, procedure_name: "" }), null);
});
