import { useState } from "react";
import api from "../services/api";
import { formatMoney, parseMoney } from "../services/money";
import { whatsappLink } from "../services/whatsapp";
import { paymentMethods, paymentMethodLabel } from "../services/paymentMethods";
import PaymentCorrection from "./PaymentCorrection";

export default function ReceptionDetails({ appointment, onUpdated }) {
  const charge = appointment.charge;
  const [amount, setAmount] = useState(charge ? (charge.amount_cents / 100).toFixed(2).replace(".", ",") : "");
  const [paymentMethod, setPaymentMethod] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const link = whatsappLink(appointment);
  const cancelled = appointment.status === "cancelled";
  const paid = charge?.status === "paid";

  async function save(event) {
    event.preventDefault();
    const cents = parseMoney(amount);
    if (!cents) { setError("Informe um valor válido, por exemplo 150,00."); return; }
    setError(""); setSaving(true);
    try {
      const response = await api.put(`/reception/appointments/${appointment.id}/charge`, { amount_cents: cents, expected_version: charge?.version ?? null });
      onUpdated(response.status === 202 ? "Alteração de valor enviada para aprovação; o valor anterior continua válido." : "Valor salvo. O pagamento continua pendente até ser confirmado.");
    } catch (err) { setError(err.response?.data?.message || "Não foi possível salvar o valor. Tente novamente."); }
    finally { setSaving(false); }
  }
  async function confirmPayment() {
    if (!charge || !paymentMethod || !window.confirm(`Confirma que recebeu ${formatMoney(charge.amount_cents)} de ${appointment.patient.name} por ${paymentMethodLabel(paymentMethod)}? Esta confirmação não poderá ser desfeita nesta versão.`)) return;
    setSaving(true); setError("");
    try {
      await api.post(`/reception/appointments/${appointment.id}/charge/confirm`, { expected_version: charge.version, payment_method: paymentMethod });
      onUpdated("Pagamento confirmado e disponibilizado ao financeiro.");
    } catch (err) { setError(err.response?.data?.message || "Não foi possível confirmar o pagamento. Atualize a tela e tente novamente."); }
    finally { setSaving(false); }
  }
  return <section id="reception-details" className="reception-details" aria-label={`Detalhes de ${appointment.patient?.name}`}>
    <div className="list-heading"><div><span className="section-kicker">PACIENTE SELECIONADO</span><h2>{appointment.patient?.name}</h2><p>{appointment.procedure_name || "Exame ou atendimento não informado"} · {appointment.starts_at.slice(11, 16)} · Brasília</p></div></div>
    <div className="reception-detail-grid"><div><h3>Confirmação de presença</h3><p>A mensagem inclui o nome do paciente, exame e horário. Confira o número, a mensagem e a autorização do paciente antes de enviar pelo WhatsApp.</p>{["scheduled", "confirmed", "rescheduled"].includes(appointment.status) ? link ? <a className="whatsapp-button" href={link} target="_blank" rel="noopener noreferrer">Confirmar presença via WhatsApp ↗</a> : <p className="reception-hint">Para preparar a mensagem, cadastre um celular brasileiro com DDD no paciente e informe o exame ou atendimento na agenda.</p> : <p className="reception-hint">Disponível para consultas agendadas, confirmadas ou reagendadas.</p>}<p className="reception-hint">Abrir o WhatsApp não confirma a presença automaticamente.</p></div>
      <div><h3>Pagamento</h3><p>{paid ? `Pagamento confirmado: ${formatMoney(charge.amount_cents)} · ${paymentMethodLabel(charge.payment_method)}.` : cancelled ? "Consulta cancelada: não é possível registrar pagamento." : charge ? `Pendente: ${formatMoney(charge.amount_cents)}.` : "Nenhum valor registrado para esta consulta."}</p>
        {!paid && !cancelled && <><form className="reception-charge-form" onSubmit={save}><label htmlFor="charge-amount">Valor da consulta (R$)</label><div><input id="charge-amount" inputMode="decimal" value={amount} onChange={event => setAmount(event.target.value)} placeholder="Ex.: 150,00" maxLength={10} required /><button disabled={saving}>{saving ? "Salvando..." : charge ? "Atualizar valor" : "Salvar valor"}</button></div></form>{charge && <div className="reception-payment-method"><label htmlFor="payment-method">Forma de pagamento</label><select id="payment-method" value={paymentMethod} onChange={event => setPaymentMethod(event.target.value)}><option value="">Selecione como foi pago</option>{Object.entries(paymentMethods).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select><button type="button" className="secondary confirm-payment" disabled={saving || !paymentMethod || parseMoney(amount) !== charge.amount_cents} onClick={confirmPayment}>Confirmar pagamento recebido</button></div>}<p className="reception-hint">Confirme somente depois de receber o valor integral. Salve alterações no valor antes de confirmar. Pagamentos parciais e estornos ainda não são suportados.</p></>}
        {paid && <><PaymentCorrection appointmentId={appointment.id} version={charge.version} currentMethod={charge.payment_method} /><p className="reception-hint">Correções da forma exigem aprovação. Estornos ainda não são suportados.</p></>}{error && <p className="error notice" role="alert">{error}</p>}
      </div></div>
  </section>;
}
