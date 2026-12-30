import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { ticketCategories } from "../services/appointmentStatus";

function CloseCallForm({ ticket, onClosed }) {
  const [outcome, setOutcome] = useState("");
  const [observation, setObservation] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  async function submit(event) {
    event.preventDefault();
    if (busy || !outcome || observation.trim().length < 3 || ticket.close_after_seconds > 0) return;
    if (!window.confirm("Encerrar esta chamada sem atendimento? A observação será registrada no histórico do médico.")) return;
    setBusy(true); setError("");
    try {
      await api.post("/queue/doctor/close-without-attendance", { outcome, observation: observation.trim(), appointment_id: ticket.appointment_id, call_version: ticket.call_version });
      onClosed();
    } catch (err) { setError(err.response?.data?.message || "Não foi possível encerrar a chamada."); }
    finally { setBusy(false); }
  }
  return <details className="queue-close-form"><summary>Encerrar chamada sem atendimento</summary><form onSubmit={submit}><p>Aguarde pelo menos 10 minutos após a chamada. Se já houver evolução clínica, conclua o atendimento normalmente.</p><label>Motivo<select required value={outcome} onChange={event => setOutcome(event.target.value)}><option value="">Selecione</option><option value="no_show">Paciente não compareceu</option><option value="other">Outro motivo</option></select></label><label>Observação<textarea required minLength={3} maxLength={1000} rows={3} value={observation} onChange={event => setObservation(event.target.value)} placeholder="Descreva o que aconteceu" /></label>{ticket.close_after_seconds > 0 && <small>Aguarde aproximadamente {Math.ceil(ticket.close_after_seconds / 60)} minuto(s) para encerrar.</small>}{error && <p className="error notice" role="alert">{error}</p>}<button type="submit" className="secondary" disabled={busy || ticket.close_after_seconds > 0 || !outcome || observation.trim().length < 3}>{busy ? "Registrando..." : "Encerrar chamada"}</button></form></details>;
}

export default function MedicalQueue() {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [revision, setRevision] = useState(0);
  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const id = ++sequence;
      api.get("/queue/doctor").then(response => { if (active && id === sequence) { setData(response.data); setError(""); } })
        .catch(() => { if (active && id === sequence) { setData(null); setError("Não foi possível carregar sua fila."); } });
    };
    load();
    const timer = setInterval(load, 5000);
    window.addEventListener("focus", load);
    return () => { active = false; clearInterval(timer); window.removeEventListener("focus", load); };
  }, [revision]);
  async function callNext() {
    if (busy) return;
    setBusy(true); setError("");
    try { await api.post("/queue/doctor/call-next"); setRevision(value => value + 1); }
    catch (err) { setError(err.response?.data?.message || "Não foi possível chamar a próxima senha."); setRevision(value => value + 1); }
    finally { setBusy(false); }
  }
  return <section className="dashboard-panel medical-queue"><div className="panel-heading"><div><span className="section-kicker">FILA MÉDICA</span><h2>Seu próximo atendimento</h2><p>Atualização automática a cada 5 segundos.</p></div></div>
    {error && <p className="error notice" role="alert">{error}</p>}{data?.emergency_waiting_count > 0 && <p className="queue-warning" role="alert">Há {data.emergency_waiting_count} senha(s) marcada(s) como emergência aguardando você. Acione imediatamente a equipe clínica; a fila não substitui avaliação ou atendimento de urgência.</p>}
    {!data && !error ? <p role="status">Carregando fila...</p> : data && (data.active ? <div className="active-ticket"><span className="section-kicker">SENHA CHAMADA</span><strong className="active-ticket-code">{data.active.code}</strong><p><strong>{data.active.patient_name}</strong></p><p>Exame / atendimento: {data.active.procedure_name || "Não informado"}</p><p>Categoria: {ticketCategories[data.active.category] || "Não informada"}</p><Link className="queue-action-link" to={`/atendimento/${data.active.appointment_id}`}>Abrir atendimento →</Link><small>Finalize este atendimento para chamar a próxima senha.</small><CloseCallForm key={`${data.active.appointment_id}-${data.active.call_version}`} ticket={data.active} onClosed={() => setRevision(value => value + 1)} /></div> : <div className="queue-next"><p>{data.waiting_count} {data.waiting_count === 1 ? "paciente aguardando" : "pacientes aguardando"} você hoje.</p><button disabled={busy || data.waiting_count === 0} onClick={callNext}>{busy ? "Chamando..." : "Chamar próxima senha"}</button><small>A prioridade escolhida é aplicada apenas aos seus pacientes.</small></div>)}
  </section>;
}
