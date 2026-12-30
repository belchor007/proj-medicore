import { useState } from "react";
import api from "../services/api";
import { paymentMethods } from "../services/paymentMethods";

export default function PaymentCorrection({ appointmentId, version, currentMethod }) {
  const [open, setOpen] = useState(false);
  const [method, setMethod] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  async function submit(event) {
    event.preventDefault();
    if (!method || method === currentMethod) return;
    setBusy(true); setError("");
    try { await api.post(`/appointments/${appointmentId}/payment-method-request`, { payment_method: method, expected_version: version }); setMessage("Solicitação enviada ao responsável do seu setor. A forma anterior permanece válida até a aprovação."); setOpen(false); }
    catch (err) { setError(err.response?.data?.message || "Não foi possível enviar a solicitação."); }
    finally { setBusy(false); }
  }
  return <div className="payment-correction">{message ? <p role="status">{message}</p> : !open ? <button type="button" className="text-button" onClick={() => setOpen(true)}>Solicitar correção</button> : <form onSubmit={submit}><label>Nova forma de pagamento<select value={method} onChange={event => setMethod(event.target.value)} required><option value="">Selecione</option>{Object.entries(paymentMethods).filter(([value]) => value !== currentMethod).map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></label><div className="actions"><button disabled={busy || !method}>Solicitar aprovação</button><button type="button" className="secondary" disabled={busy} onClick={() => setOpen(false)}>Fechar</button></div></form>}{error && <p className="error notice" role="alert">{error}</p>}</div>;
}
